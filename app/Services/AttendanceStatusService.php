<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Status absensi harian (TIDAK disimpan, selalu dihitung). Aturan, berurutan:
 *  1. Ada leave_request APPROVED yang mencakup tanggal itu -> Cuti / Sakit / Izin.
 *  2. Bukan hari kerja (config attendance.work_days)      -> Libur.
 *  3. Ada check_in                                          -> Hadir, atau Terlambat bila
 *     jam masuk (WIB, per menit) lewat start_time + late_tolerance_minutes.
 *  4. Tanggal sebelum hari ini tanpa check_in               -> Tidak hadir.
 *  5. Hari ini (atau setelahnya) tanpa check_in             -> Belum absen.
 *
 * Banyak user sekaligus / rekap bulanan: 1 query absensi + 1 query izin (tanpa N+1).
 */
class AttendanceStatusService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Tanggal hari ini (WIB), "Y-m-d". */
    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    public static function isWorkDay(DateTimeInterface|string $date): bool
    {
        $day = CarbonImmutable::parse(self::dateString($date), self::TIMEZONE)->dayOfWeekIso;

        return in_array($day, array_map('intval', (array) config('attendance.work_days', [])), true);
    }

    /**
     * Terlambat bila jam check-in (WIB, dibulatkan ke bawah per menit) lewat
     * start_time + late_tolerance_minutes pada tanggal kerja itu.
     */
    public static function isLateAt(DateTimeInterface $checkIn, DateTimeInterface|string $date): bool
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) config('attendance.start_time', '08:00')) + [1 => 0]);

        $deadline = CarbonImmutable::parse(self::dateString($date), self::TIMEZONE)
            ->setTime($hour, $minute)
            ->addMinutes((int) config('attendance.late_tolerance_minutes', 0));

        $at = CarbonImmutable::instance($checkIn)->timezone(self::TIMEZONE)->startOfMinute();

        return $at->gt($deadline);
    }

    /**
     * Aturan status untuk satu tanggal dari data yang sudah dimuat.
     * $leave harus pengajuan APPROVED yang mencakup tanggal itu (atau null).
     */
    public static function resolve(string $date, ?Attendance $attendance, ?LeaveRequest $leave, ?string $today = null): AttendanceStatus
    {
        $today ??= self::today();

        return match (true) {
            $leave !== null => AttendanceStatus::fromLeave($leave->type),
            ! self::isWorkDay($date) => AttendanceStatus::Libur,
            $attendance?->check_in_at !== null => self::isLateAt($attendance->check_in_at, $date)
                ? AttendanceStatus::Terlambat
                : AttendanceStatus::Hadir,
            $date < $today => AttendanceStatus::TidakHadir,
            default => AttendanceStatus::BelumAbsen,
        };
    }

    /**
     * Status satu user pada satu tanggal.
     */
    public function statusFor(User|int $user, DateTimeInterface|string $date): AttendanceStatus
    {
        return $this->forUsers(collect([$user]), $date)->first()['status'];
    }

    /**
     * Status banyak user pada satu tanggal (2 query).
     *
     * @param  Collection<int, User|int>  $users
     * @return Collection<int, array{status: AttendanceStatus, attendance: ?Attendance, leave: ?LeaveRequest}> key = user_id
     */
    public function forUsers(Collection $users, DateTimeInterface|string $date, array $with = []): Collection
    {
        $date = self::dateString($date);
        $ids = $users->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)->values();

        $attendances = $ids->isEmpty() ? collect() : Attendance::query()
            ->whereIn('user_id', $ids)
            ->where('date', $date)
            ->with($with)
            ->get()
            ->keyBy('user_id');

        $leaves = $ids->isEmpty() ? collect() : LeaveRequest::query()
            ->approved()
            ->coveringDate($date)
            ->whereIn('user_id', $ids)
            ->orderBy('start_date')
            ->get()
            ->groupBy('user_id')
            ->map->first();

        $today = self::today();

        return $ids->mapWithKeys(function (int $id) use ($attendances, $leaves, $date, $today) {
            $attendance = $attendances->get($id);
            $leave = $leaves->get($id);

            return [$id => [
                'status' => self::resolve($date, $attendance, $leave, $today),
                'attendance' => $attendance,
                'leave' => $leave,
            ]];
        });
    }

    /**
     * Rekap bulanan ("Y-m"). Hanya hari kerja dari awal bulan s.d. hari ini (bulan berjalan)
     * atau akhir bulan yang dihitung. Hari ini yang masih "Belum absen" tidak dihitung
     * sebagai hari kerja. Hadir = tepat waktu + terlambat.
     * Kehadiran % = hadir / hari kerja (izin/sakit/cuti tidak dihitung hadir).
     *
     * @param  Collection<int, User|int>  $users
     * @return Collection<int, array{work_days: int, present: int, late: int, izin: int, sakit: int, cuti: int, absent: int, percent: ?int, days: list<array{date: string, status: AttendanceStatus, attendance: ?Attendance, leave: ?LeaveRequest}>}> key = user_id
     */
    public function monthlyRecap(Collection $users, string $month): Collection
    {
        $start = CarbonImmutable::parse($month.'-01', self::TIMEZONE)->startOfMonth();
        $today = self::today();
        $end = min($start->endOfMonth()->toDateString(), $today);
        $ids = $users->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)->values();

        $dates = $end < $start->toDateString()
            ? []
            : array_map(fn ($d) => $d->toDateString(), iterator_to_array(CarbonPeriod::create($start->toDateString(), $end)));

        $attendances = $ids->isEmpty() || $dates === [] ? collect() : Attendance::query()
            ->whereIn('user_id', $ids)
            ->whereBetween('date', [$dates[0], end($dates)])
            ->get(['id', 'user_id', 'date', 'area_id', 'check_in_at', 'check_out_at'])
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->keyBy(fn (Attendance $a) => $a->date->toDateString()));

        $leaves = $ids->isEmpty() || $dates === [] ? collect() : LeaveRequest::query()
            ->approved()
            ->overlapping($dates[0], end($dates))
            ->whereIn('user_id', $ids)
            ->orderBy('start_date')
            ->get()
            ->groupBy('user_id');

        return $ids->mapWithKeys(function (int $id) use ($dates, $attendances, $leaves, $today) {
            $userAttendances = $attendances->get($id, collect());
            $userLeaves = $leaves->get($id, collect());
            $row = ['work_days' => 0, 'present' => 0, 'late' => 0, 'izin' => 0, 'sakit' => 0, 'cuti' => 0, 'absent' => 0, 'days' => []];

            foreach ($dates as $date) {
                $attendance = $userAttendances->get($date);
                $leave = $userLeaves->first(fn (LeaveRequest $l) => $l->covers($date));
                $status = self::resolve($date, $attendance, $leave, $today);
                $row['days'][] = compact('date', 'status', 'attendance', 'leave');

                if (! self::isWorkDay($date) || $status === AttendanceStatus::BelumAbsen) {
                    continue;
                }

                $row['work_days']++;
                match ($status) {
                    AttendanceStatus::Hadir => $row['present']++,
                    AttendanceStatus::Terlambat => [$row['present']++, $row['late']++],
                    AttendanceStatus::Izin => $row['izin']++,
                    AttendanceStatus::Sakit => $row['sakit']++,
                    AttendanceStatus::Cuti => $row['cuti']++,
                    AttendanceStatus::TidakHadir => $row['absent']++,
                    default => null,
                };
            }

            $row['percent'] = self::percent($row['present'], $row['work_days']);

            return [$id => $row];
        });
    }

    /** Persen bulat; null bila penyebut 0. */
    public static function percent(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round($part / $whole * 100) : null;
    }

    private static function dateString(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface
            ? CarbonImmutable::instance($date)->toDateString()
            : CarbonImmutable::parse($date)->toDateString();
    }
}
