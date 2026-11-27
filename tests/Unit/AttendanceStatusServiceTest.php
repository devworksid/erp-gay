<?php

namespace Tests\Unit;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceStatusService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Aturan status absensi harian. "Hari ini" = Jumat 20 Nov 2026 (WIB).
 * Minggu: 15 & 22 Nov. Sabtu 21 Nov (hari kerja default).
 */
class AttendanceStatusServiceTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private AttendanceStatusService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));
        config([
            'attendance.start_time' => '08:00',
            'attendance.late_tolerance_minutes' => 0,
            'attendance.work_days' => [1, 2, 3, 4, 5, 6],
        ]);

        $this->service = app(AttendanceStatusService::class);
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function statusOn(string $date): AttendanceStatus
    {
        return $this->service->statusFor($this->user, $date);
    }

    private function checkIn(string $date, ?string $in = '07:45', ?string $out = '17:00'): Attendance
    {
        return Attendance::factory()->for($this->user)->on($date, $in, $out)->create();
    }

    // ---------------------------------------------------------------------
    // 1. Izin approved
    // ---------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: AttendanceStatus}> */
    public static function leaveTypes(): array
    {
        return [
            'cuti' => ['cuti', AttendanceStatus::Cuti],
            'sakit' => ['sakit', AttendanceStatus::Sakit],
            'izin' => ['izin', AttendanceStatus::Izin],
        ];
    }

    #[DataProvider('leaveTypes')]
    public function test_approved_leave_covering_date_wins(string $type, AttendanceStatus $expected): void
    {
        LeaveRequest::factory()->for($this->user)->type($type)->approved()->between('2026-11-17', '2026-11-19')->create();
        // Absen di hari izin pun tetap izin (aturan 1 paling atas).
        $this->checkIn('2026-11-18');

        $this->assertSame($expected, $this->statusOn('2026-11-17'));
        $this->assertSame($expected, $this->statusOn('2026-11-18'));
        $this->assertSame($expected, $this->statusOn('2026-11-19'));
        $this->assertSame(AttendanceStatus::TidakHadir, $this->statusOn('2026-11-16'));
    }

    public function test_approved_leave_wins_over_holiday(): void
    {
        LeaveRequest::factory()->for($this->user)->type('cuti')->approved()->between('2026-11-14', '2026-11-16')->create();

        $this->assertSame(AttendanceStatus::Cuti, $this->statusOn('2026-11-15')); // Minggu
    }

    public function test_pending_and_rejected_leave_are_ignored(): void
    {
        LeaveRequest::factory()->for($this->user)->type('sakit')->between('2026-11-17')->create();
        LeaveRequest::factory()->for($this->user)->type('cuti')->rejected()->between('2026-11-18')->create();

        $this->assertSame(AttendanceStatus::TidakHadir, $this->statusOn('2026-11-17'));
        $this->assertSame(AttendanceStatus::TidakHadir, $this->statusOn('2026-11-18'));
    }

    public function test_leave_of_another_user_is_ignored(): void
    {
        LeaveRequest::factory()->type('sakit')->approved()->between('2026-11-17')->create();

        $this->assertSame(AttendanceStatus::TidakHadir, $this->statusOn('2026-11-17'));
    }

    // ---------------------------------------------------------------------
    // 2. Libur
    // ---------------------------------------------------------------------

    public function test_non_work_day_is_holiday_even_with_check_in(): void
    {
        $this->checkIn('2026-11-15');

        $this->assertSame(AttendanceStatus::Libur, $this->statusOn('2026-11-15'));
        $this->assertSame(AttendanceStatus::Libur, $this->statusOn('2026-11-22'));
        $this->assertSame(AttendanceStatus::BelumAbsen, $this->statusOn('2026-11-21')); // Sabtu = hari kerja
    }

    public function test_work_days_follow_config(): void
    {
        config(['attendance.work_days' => [1, 2, 3, 4, 5]]);

        $this->assertSame(AttendanceStatus::Libur, $this->statusOn('2026-11-14')); // Sabtu
        $this->assertFalse(AttendanceStatusService::isWorkDay('2026-11-21'));
        $this->assertTrue(AttendanceStatusService::isWorkDay('2026-11-20'));
    }

    // ---------------------------------------------------------------------
    // 3. Hadir / terlambat
    // ---------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: int, 2: string, 3: AttendanceStatus}> */
    public static function checkInTimes(): array
    {
        return [
            'sebelum jam masuk' => ['08:00', 0, '07:59', AttendanceStatus::Hadir],
            'tepat jam masuk' => ['08:00', 0, '08:00', AttendanceStatus::Hadir],
            'lewat 1 menit' => ['08:00', 0, '08:01', AttendanceStatus::Terlambat],
            'dalam toleransi' => ['08:00', 10, '08:10', AttendanceStatus::Hadir],
            'lewat toleransi' => ['08:00', 10, '08:11', AttendanceStatus::Terlambat],
            'jam masuk lain' => ['09:00', 0, '08:45', AttendanceStatus::Hadir],
            'jam masuk lain, telat' => ['09:00', 0, '09:05', AttendanceStatus::Terlambat],
        ];
    }

    #[DataProvider('checkInTimes')]
    public function test_present_or_late_follows_config(string $start, int $tolerance, string $in, AttendanceStatus $expected): void
    {
        config(['attendance.start_time' => $start, 'attendance.late_tolerance_minutes' => $tolerance]);
        $attendance = $this->checkIn('2026-11-19', $in);

        $this->assertSame($expected, $this->statusOn('2026-11-19'));
        $this->assertSame($expected === AttendanceStatus::Terlambat, $attendance->fresh()->is_late);
    }

    public function test_seconds_after_start_time_are_not_late(): void
    {
        Attendance::factory()->for($this->user)->create([
            'date' => '2026-11-19',
            'check_in_at' => CarbonImmutable::parse('2026-11-19 08:00:45', self::TZ)->utc(),
        ]);

        $this->assertSame(AttendanceStatus::Hadir, $this->statusOn('2026-11-19'));
    }

    public function test_today_with_check_in_is_present(): void
    {
        $this->checkIn('2026-11-20', '07:50', null);

        $this->assertSame(AttendanceStatus::Hadir, $this->statusOn('2026-11-20'));
    }

    // ---------------------------------------------------------------------
    // 4 & 5. Tidak hadir / belum absen
    // ---------------------------------------------------------------------

    public function test_past_work_day_without_check_in_is_absent(): void
    {
        $this->assertSame(AttendanceStatus::TidakHadir, $this->statusOn('2026-11-19'));
    }

    public function test_attendance_row_without_check_in_counts_as_absent(): void
    {
        $this->checkIn('2026-11-19', null, null);

        $this->assertSame(AttendanceStatus::TidakHadir, $this->statusOn('2026-11-19'));
    }

    public function test_today_without_check_in_is_not_yet(): void
    {
        $this->assertSame(AttendanceStatus::BelumAbsen, $this->statusOn('2026-11-20'));
        $this->assertSame(AttendanceStatus::BelumAbsen, $this->statusOn('2026-11-21')); // akan datang
    }

    // ---------------------------------------------------------------------
    // Model
    // ---------------------------------------------------------------------

    public function test_one_attendance_per_user_per_date(): void
    {
        $this->checkIn('2026-11-19');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->checkIn('2026-11-19', '09:00');
    }

    public function test_work_duration_format(): void
    {
        $this->assertSame('8 j 15 m', $this->checkIn('2026-11-18', '08:00', '16:15')->work_duration);
        $this->assertNull($this->checkIn('2026-11-19', '08:00', null)->work_duration);
    }

    public function test_leave_scopes(): void
    {
        $a = LeaveRequest::factory()->for($this->user)->approved()->between('2026-11-10', '2026-11-12')->create();
        LeaveRequest::factory()->for($this->user)->between('2026-11-11')->create();

        $this->assertSame([$a->id], LeaveRequest::approved()->coveringDate('2026-11-11')->pluck('id')->all());
        $this->assertSame([], LeaveRequest::approved()->coveringDate('2026-11-13')->pluck('id')->all());
        $this->assertSame('Izin', $a->typeLabel());
        $this->assertSame('Disetujui', $a->statusLabel());
    }

    // ---------------------------------------------------------------------
    // Banyak user & rekap bulanan
    // ---------------------------------------------------------------------

    public function test_for_users_uses_two_queries(): void
    {
        $users = User::factory()->count(5)->create();
        foreach ($users as $i => $u) {
            Attendance::factory()->for($u)->on('2026-11-19', $i % 2 ? '08:30' : '07:30')->create();
        }
        LeaveRequest::factory()->for($users[0])->approved()->type('sakit')->between('2026-11-19')->create();

        DB::enableQueryLog();
        $result = $this->service->forUsers($users, '2026-11-19');
        $this->assertCount(2, DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(
            ['sakit', 'terlambat', 'hadir', 'terlambat', 'hadir'],
            $result->map(fn ($r) => $r['status']->value)->values()->all(),
        );
    }

    public function test_monthly_recap_counts_work_days_until_today(): void
    {
        // Nov 2026 s.d. Jumat 20 Nov: 20 hari - 3 Minggu (1, 8, 15) = 17 hari kerja.
        // Hari ini belum absen -> tidak dihitung -> 16.
        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06', '2026-11-07',
            '2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12'] as $date) {
            $this->checkIn($date);
        }
        $this->checkIn('2026-11-13', '08:20');                    // terlambat
        $this->checkIn('2026-11-15');                             // Minggu: tidak dihitung
        LeaveRequest::factory()->for($this->user)->type('sakit')->approved()->between('2026-11-16', '2026-11-17')->create();
        LeaveRequest::factory()->for($this->user)->type('cuti')->approved()->between('2026-11-14')->create();
        LeaveRequest::factory()->for($this->user)->type('izin')->between('2026-11-18')->create(); // pending
        // Tidak hadir: 18 (izin masih pending) dan 19 -> 2 hari.

        $row = $this->service->monthlyRecap(collect([$this->user]), '2026-11')->get($this->user->id);

        $this->assertSame(16, $row['work_days']);
        $this->assertSame(11, $row['present']);
        $this->assertSame(1, $row['late']);
        $this->assertSame(2, $row['sakit']);
        $this->assertSame(1, $row['cuti']);
        $this->assertSame(0, $row['izin']);
        $this->assertSame(2, $row['absent']);
        $this->assertSame(69, $row['percent']); // 11 / 16
        $this->assertCount(20, $row['days']);
    }

    public function test_monthly_recap_counts_today_once_checked_in(): void
    {
        $this->checkIn('2026-11-20', '07:55', null);

        $row = $this->service->monthlyRecap(collect([$this->user]), '2026-11')->get($this->user->id);

        $this->assertSame(17, $row['work_days']);
        $this->assertSame(1, $row['present']);
    }

    public function test_monthly_recap_past_and_future_month(): void
    {
        // Okt 2026: 31 hari - 4 Minggu (4, 11, 18, 25) = 27 hari kerja.
        $past = $this->service->monthlyRecap(collect([$this->user]), '2026-10')->get($this->user->id);
        $this->assertSame(27, $past['work_days']);
        $this->assertSame(27, $past['absent']);
        $this->assertSame(0, $past['percent']);

        $future = $this->service->monthlyRecap(collect([$this->user]), '2026-12')->get($this->user->id);
        $this->assertSame(0, $future['work_days']);
        $this->assertNull($future['percent']);
    }
}
