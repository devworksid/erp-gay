<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\AttendanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_warns_when_there_are_no_sales(): void
    {
        User::factory()->asm()->create();

        $this->artisan('db:seed', ['--class' => AttendanceSeeder::class])
            ->expectsOutputToContain('DailyTaskSeeder')
            ->assertExitCode(0);

        $this->assertSame(0, Attendance::count());
    }

    public function test_seeds_attendance_and_leave_requests_idempotently(): void
    {
        User::factory()->master()->create();
        User::factory()->asm()->create();
        User::factory()->count(4)->create();
        User::factory()->create(['is_active' => false]);

        $this->seed(AttendanceSeeder::class);
        $count = Attendance::count();

        $this->assertGreaterThan(80, $count);
        $this->assertSame(5, LeaveRequest::where('status', 'approved')->count());
        $this->assertSame(2, LeaveRequest::where('status', 'pending')->count());
        // Hanya hari kerja, tanpa absensi untuk hari Minggu, tanpa pulang untuk hari ini.
        $this->assertSame(0, Attendance::whereIn('date', ['2026-11-15', '2026-11-08'])->count());
        $this->assertSame(0, Attendance::where('date', '2026-11-20')->whereNotNull('check_out_at')->count());
        $this->assertSame(0, Attendance::whereNotNull('check_in_photo_path')->count());

        $this->seed(AttendanceSeeder::class);
        $this->assertSame($count, Attendance::count());
        $this->assertSame(7, LeaveRequest::count());
    }
}
