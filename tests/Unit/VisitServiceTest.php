<?php

namespace Tests\Unit;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Services\VisitService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * VisitService: jarak haversine, radius, akurasi, satu kunjungan aktif, sinkron status task.
 */
class VisitServiceTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = -7.4722;

    private const LNG = 112.4338;

    private VisitService $service;

    private User $asm;

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        config(['visits.max_distance_meters' => 100, 'visits.max_gps_accuracy_meters' => 100, 'visits.allow_outside_radius' => false]);

        $this->service = app(VisitService::class);
        $area = Area::factory()->create();
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $area->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->outlet = Outlet::factory()->create(['area_id' => $area->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('toko.jpg', 800, 600);
    }

    private function errorKey(callable $fn): string
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return array_key_first($e->errors());
        }
        $this->fail('ValidationException tidak dilempar.');
    }

    public function test_haversine_distance(): void
    {
        $this->assertSame(0.0, VisitService::distanceMeters(self::LAT, self::LNG, self::LAT, self::LNG));
        // 0,001° lintang ≈ 111,2 m.
        $this->assertEqualsWithDelta(111.2, VisitService::distanceMeters(self::LAT, self::LNG, self::LAT + 0.001, self::LNG), 0.5);
        // Jakarta (Monas) -> Surabaya (Tugu Pahlawan) ≈ 663 km.
        $this->assertEqualsWithDelta(663000, VisitService::distanceMeters(-6.1754, 106.8272, -7.2459, 112.7378), 3000);
    }

    public function test_radius_rule(): void
    {
        $visit = $this->service->checkIn($this->asm, $this->outlet, self::LAT + 0.0005, self::LNG, 10, $this->photo()); // ±56 m
        $this->assertEqualsWithDelta(55.6, $visit->check_in_distance, 0.5);
        $this->assertFalse($visit->outside_radius);
        Storage::disk('local')->assertExists($visit->check_in_photo_path);

        $this->service->cancel($visit, 'uji');
        $this->assertSame('location', $this->errorKey(fn () => $this->service->checkIn($this->asm, $this->outlet, self::LAT + 0.002, self::LNG, 10, $this->photo()))); // ±222 m

        // Bila diizinkan, di luar radius tetap boleh tetapi ditandai.
        config(['visits.allow_outside_radius' => true]);
        $outside = $this->service->checkIn($this->asm, $this->outlet, self::LAT + 0.002, self::LNG, 10, $this->photo());
        $this->assertTrue($outside->outside_radius);
    }

    public function test_accuracy_rule(): void
    {
        $this->assertSame('accuracy', $this->errorKey(fn () => $this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 150, $this->photo())));
        $this->assertNotNull($this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 100, $this->photo()));
    }

    public function test_only_one_active_visit_and_photo_removed_on_failure(): void
    {
        $first = $this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 10, $this->photo());
        $this->assertTrue($this->service->activeVisitFor($this->asm)->is($first));

        $this->assertSame('visit', $this->errorKey(fn () => $this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 10, $this->photo())));
        $this->assertCount(1, Storage::disk('local')->allFiles('visits'));

        $this->service->finish($first, 'tidak_order', null);
        $this->assertNull($this->service->activeVisitFor($this->asm));
        $this->assertNotNull($this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 10, $this->photo()));
    }

    public function test_task_status_follows_visit(): void
    {
        $task = DailyTask::factory()->create([
            'outlet_id' => $this->outlet->id, 'area_id' => $this->outlet->area_id, 'sales_id' => $this->asm->id, 'task_date' => '2026-11-20',
        ]);

        $visit = $this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 10, $this->photo());
        $this->assertSame($task->id, $visit->daily_task_id);
        $task->refresh();
        $this->assertSame(DailyTaskStatus::Berjalan, $task->status);
        $this->assertTrue($task->checked_in_at->equalTo($visit->check_in_at));

        // Batal -> task kembali dijadwalkan.
        $this->service->cancel($visit, 'Salah outlet');
        $task->refresh();
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $task->status);
        $this->assertNull($task->checked_in_at);

        // Check-in lagi lalu selesai -> task selesai.
        $visit = $this->service->checkIn($this->asm, $this->outlet, self::LAT, self::LNG, 10, $this->photo());
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:25:00', 'Asia/Jakarta'));
        $visit = $this->service->finish($visit, 'ada_order', 'Order 10 karton', [$this->photo(), $this->photo()], self::LAT, self::LNG);

        $this->assertSame(VisitStatus::Selesai, $visit->status);
        $this->assertSame('25 menit', $visit->duration_label);
        $this->assertCount(2, $visit->photos);
        $task->refresh();
        $this->assertSame(DailyTaskStatus::Selesai, $task->status);
        $this->assertNotNull($task->completed_at);

        // Kunjungan selesai tidak bisa dibatalkan / diselesaikan lagi.
        $this->assertSame('visit', $this->errorKey(fn () => $this->service->cancel($visit, 'x')));
        $this->assertSame('visit', $this->errorKey(fn () => $this->service->finish($visit, 'ada_order', null)));
    }
}
