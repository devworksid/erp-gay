<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Logika absen masuk/pulang untuk ASM dan Sales (nanti).
 * Foto disimpan di storage/app/private/attendances, diakses lewat route terproteksi.
 */
class AttendanceService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const PHOTO_DISK = 'public';

    public const PHOTO_DIR = 'attendances';

    public function __construct(private SettingService $settings) {}

    /**
     * Absen masuk. Waktu check-in diambil dari server (WIB).
     * Status terlambat dihitung dan disimpan (tidak dihitung ulang bila pengaturan berubah).
     *
     * @throws \InvalidArgumentException bila sudah absen masuk hari ini
     */
    public function checkIn(User $user, UploadedFile $photo, float $latitude, float $longitude): Attendance
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $date = $now->toDateString();

        $existing = Attendance::query()
            ->where('user_id', $user->id)
            ->where('date', $date)
            ->first();

        if ($existing?->check_in_at !== null) {
            throw new \InvalidArgumentException('Anda sudah absen masuk hari ini.');
        }

        [$status, $lateMinutes] = $this->calculateLateStatus($now, $date);

        $photoPath = $this->storePhoto($photo, $user->id, $date, 'in');

        $data = [
            'user_id' => $user->id,
            'date' => $date,
            'area_id' => $user->area_id,
            'check_in_at' => $now,
            'check_in_latitude' => $latitude,
            'check_in_longitude' => $longitude,
            'check_in_photo_path' => $photoPath,
            'check_in_status' => $status,
            'late_minutes' => $lateMinutes,
        ];

        if ($existing) {
            $existing->update($data);

            return $existing->fresh();
        }

        return Attendance::query()->create($data);
    }

    /**
     * Absen pulang. Hanya bisa setelah absen masuk di hari yang sama.
     *
     * @throws \InvalidArgumentException bila belum absen masuk atau sudah absen pulang
     */
    public function checkOut(User $user, UploadedFile $photo, float $latitude, float $longitude): Attendance
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $date = $now->toDateString();

        $attendance = Attendance::query()
            ->where('user_id', $user->id)
            ->where('date', $date)
            ->first();

        if (! $attendance || $attendance->check_in_at === null) {
            throw new \InvalidArgumentException('Anda belum absen masuk hari ini.');
        }

        if ($attendance->check_out_at !== null) {
            throw new \InvalidArgumentException('Anda sudah absen pulang hari ini.');
        }

        $photoPath = $this->storePhoto($photo, $user->id, $date, 'out');

        $attendance->update([
            'check_out_at' => $now,
            'check_out_latitude' => $latitude,
            'check_out_longitude' => $longitude,
            'check_out_photo_path' => $photoPath,
        ]);

        return $attendance->fresh();
    }

    /**
     * Hitung status terlambat dan jumlah menit keterlambatan.
     * Bandingkan jam check-in (WIB, per menit, detik diabaikan) dengan jam masuk + toleransi.
     * Jam masuk dan toleransi dibaca dari settings (bisa diubah Master).
     *
     * @return array{0: 'tepat_waktu'|'terlambat', 1: int} [status, late_minutes]
     */
    public function calculateLateStatus(CarbonImmutable $checkInTime, string $date): array
    {
        $startTime = (string) $this->settings->get('attendance_start_time', '08:00');
        $tolerance = max(0, min(120, (int) $this->settings->get('attendance_late_tolerance', 0)));

        [$hour, $minute] = array_map('intval', explode(':', $startTime) + [1 => 0]);

        $deadline = CarbonImmutable::parse($date, self::TIMEZONE)
            ->setTime($hour, $minute)
            ->addMinutes($tolerance);

        // Bulatkan check-in ke bawah per menit (detik diabaikan)
        $checkIn = $checkInTime->timezone(self::TIMEZONE)->startOfMinute();

        if ($checkIn->lte($deadline)) {
            return ['tepat_waktu', 0];
        }

        $lateMinutes = (int) $deadline->diffInMinutes($checkIn);

        return ['terlambat', $lateMinutes];
    }

    /**
     * Absensi hari ini untuk user.
     */
    public function getTodayAttendance(User $user): ?Attendance
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();

        return Attendance::query()
            ->where('user_id', $user->id)
            ->where('date', $today)
            ->first();
    }

    /**
     * Riwayat absensi x hari terakhir (termasuk hari ini), urutkan terbaru dulu.
     *
     * @return \Illuminate\Support\Collection<int, Attendance>
     */
    public function getRecentHistory(User $user, int $days = 7): \Illuminate\Support\Collection
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $from = CarbonImmutable::parse($today, self::TIMEZONE)->subDays($days - 1)->toDateString();

        return Attendance::query()
            ->where('user_id', $user->id)
            ->whereBetween('date', [$from, $today])
            ->orderByDesc('date')
            ->get();
    }

    /**
     * Simpan foto absensi ke storage public (untuk akses langsung via URL).
     */
    private function storePhoto(UploadedFile $photo, int $userId, string $date, string $type): string
    {
        $disk = Storage::disk(self::PHOTO_DISK);
        $filename = sprintf('%s_%s_%s_%s.%s', $userId, str_replace('-', '', $date), $type, uniqid(), $photo->getClientOriginalExtension());
        $path = self::PHOTO_DIR.'/'.$filename;

        $disk->put($path, $photo->get());

        return $path;
    }
}
