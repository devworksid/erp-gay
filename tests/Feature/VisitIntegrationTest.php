<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPhoto;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Check-In & Visit Outlet langkah 2: data kunjungan di halaman lain (detail master, Daily Task per
 * Area, Jadwal Area, detail outlet, "Pakai titik ini"). "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class VisitIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private User $asm;

    private User $sales;

    private Area $kota;

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));
        Storage::fake('local');

        $this->master = User::factory()->master()->create();
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asep ASM', 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->sales = User::factory()->create(['name' => 'Andi', 'asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id, 'latitude' => -7.4722, 'longitude' => 112.4338]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** Task hari ini milik Andi + kunjungan selesai yang tertaut. */
    private function linkedVisit(array $visit = []): array
    {
        $task = DailyTask::factory()->done()->create([
            'outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'asm_id' => $this->asm->id,
        ]);
        $v = Visit::factory()->finished('toko_tutup')->create($visit + [
            'user_id' => $this->sales->id, 'outlet_id' => $this->outlet->id, 'daily_task_id' => $task->id,
            'check_in_distance' => 35, 'outside_radius' => false,
            'check_in_at' => Carbon::parse('2026-11-20 08:10', self::TZ)->utc(),
            'check_out_at' => Carbon::parse('2026-11-20 08:35', self::TZ)->utc(),
        ]);

        return [$task, $v];
    }

    // ------------------------------------------------------------------
    // 1. Detail kunjungan master
    // ------------------------------------------------------------------

    public function test_master_can_open_visit_detail_and_photos(): void
    {
        [, $visit] = $this->linkedVisit(['notes' => 'Tutup sampai siang', 'check_in_photo_path' => 'visits/t/ci.jpg']);
        $photo = VisitPhoto::create(['visit_id' => $visit->id, 'path' => 'visits/t/extra.jpg']);
        Storage::disk('local')->put('visits/t/ci.jpg', 'x');
        Storage::disk('local')->put('visits/t/extra.jpg', 'x');

        $this->actingAs($this->master)->get(route('master.visits.show', $visit))
            ->assertOk()
            ->assertSee('Toko Makmur Jaya')
            ->assertSee('Andi (Sales)')
            ->assertSee('Toko tutup')
            ->assertSee('Tutup sampai siang')
            ->assertSee('35 m')
            ->assertSee('Urutan 1')
            ->assertSee(route('visits.check-in-photo', $visit), false)
            ->assertSee(route('visits.photos.show', $photo), false)
            ->assertSee('x-data="visitMap(', false)
            ->assertDontSee('Isi Laporan');

        $this->actingAs($this->master)->get(route('visits.check-in-photo', $visit))->assertOk();
        $this->actingAs($this->master)->get(route('visits.photos.show', $photo))->assertOk();

        // ASM atasan memakai partial yang sama.
        $this->actingAs($this->asm)->get(route('asm.visits.show', $visit))->assertOk()->assertSee('Andi (Sales)')->assertSee('Toko tutup');

        // ASM lain: detail 404, foto 403, route master 403.
        $otherAsm = User::factory()->asm()->create();
        $this->actingAs($otherAsm)->get(route('asm.visits.show', $visit))->assertNotFound();
        $this->actingAs($otherAsm)->get(route('visits.check-in-photo', $visit))->assertForbidden();
        $this->actingAs($otherAsm)->get(route('visits.photos.show', $photo))->assertForbidden();
        $this->actingAs($this->asm)->get(route('master.visits.show', $visit))->assertForbidden();
    }

    // ------------------------------------------------------------------
    // 3. Daily Task per Area & Jadwal Area
    // ------------------------------------------------------------------

    public function test_daily_task_page_shows_linked_visit(): void
    {
        [, $visit] = $this->linkedVisit(['outside_radius' => true, 'check_in_distance' => 240]);
        // Kunjungan batal yang lebih baru tidak menggantikan kunjungan tertaut.
        Visit::factory()->cancelled()->create(['user_id' => $this->sales->id, 'outlet_id' => $this->outlet->id, 'daily_task_id' => $visit->daily_task_id]);

        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))
            ->assertOk()
            ->assertSee('Toko tutup')
            ->assertSee('240 m')
            ->assertSee('Di luar radius')
            ->assertSee('Lihat kunjungan')
            ->assertSee(route('master.visits.show', $visit), false);
    }

    public function test_daily_task_page_has_no_n_plus_one_for_visits(): void
    {
        foreach (range(1, 5) as $i) {
            $outlet = Outlet::factory()->create(['area_id' => $this->kota->id]);
            $task = DailyTask::factory()->create(['outlet_id' => $outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'sequence' => $i]);
            Visit::factory()->finished()->create(['user_id' => $this->sales->id, 'outlet_id' => $outlet->id, 'daily_task_id' => $task->id]);
        }

        DB::enableQueryLog();
        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))->assertOk();
        $visitQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "visits"'));
        $this->assertCount(1, $visitQueries);
    }

    public function test_area_schedule_shows_linked_visit_in_list_and_data(): void
    {
        [, $visit] = $this->linkedVisit();
        DailyTask::factory()->create(['outlet_id' => Outlet::factory()->create(['area_id' => $this->kota->id])->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'sequence' => 2]);

        $json = $this->actingAs($this->asm)->getJson(route('asm.schedules.data'))
            ->assertOk()
            ->assertJsonPath('tasks.0.visit.id', $visit->id)
            ->assertJsonPath('tasks.0.visit.result', 'toko_tutup')
            ->assertJsonPath('tasks.0.visit.result_label', 'Toko tutup')
            ->assertJsonPath('tasks.0.visit.check_in', '08.10')
            ->assertJsonPath('tasks.0.visit.check_out', '08.35')
            ->assertJsonPath('tasks.0.visit.distance', '35 m')
            ->assertJsonPath('tasks.0.visit.outside_radius', false)
            ->assertJsonPath('tasks.0.visit.url', route('asm.visits.show', $visit))
            ->assertJsonPath('tasks.1.visit', null)
            ->json();
        $this->assertCount(2, $json['tasks']);

        $this->actingAs($this->asm)->get(route('asm.schedules.index'))
            ->assertOk()->assertSee('Lihat kunjungan')->assertSee('visitTimes(t.visit)', false);
    }

    // ------------------------------------------------------------------
    // 4. Detail outlet master
    // ------------------------------------------------------------------

    public function test_outlet_detail_shows_visit_history_and_last_visit(): void
    {
        $this->actingAs($this->master)->get(route('master.outlets.show', $this->outlet))
            ->assertOk()->assertSee('Riwayat kunjungan')->assertSee('Belum pernah dikunjungi.');

        [, $visit] = $this->linkedVisit();
        Visit::factory()->finished('ada_order')->create([
            'user_id' => $this->asm->id, 'outlet_id' => $this->outlet->id,
            'check_in_at' => Carbon::parse('2026-11-18 14:00', self::TZ)->utc(),
        ]);

        $this->actingAs($this->master)->get(route('master.outlets.show', $this->outlet))
            ->assertOk()
            ->assertSee('Kunjungan terakhir: 20 Nov 2026 oleh Andi')
            ->assertSeeInOrder(['20 Nov 2026, 08.10', 'Andi', 'Sales', 'Toko tutup', '25 menit', '35 m'])
            ->assertSeeInOrder(['18 Nov 2026, 14.00', 'Asep ASM', 'ASM', 'Ada order'])
            ->assertSee(route('master.visits.show', $visit), false)
            ->assertDontSee('Titik usulan dari kunjungan terakhir'); // outlet sudah punya titik
    }

    public function test_use_visit_point_fills_outlet_location_only_for_outlet_without_point(): void
    {
        $noPoint = Outlet::factory()->withoutLocation()->create(['area_id' => $this->kota->id]);

        // Belum pernah dikunjungi: tidak ada usulan.
        $this->actingAs($this->master)->get(route('master.outlets.show', $noPoint))->assertDontSee('Titik usulan dari kunjungan terakhir');

        Visit::factory()->finished()->create([
            'user_id' => $this->sales->id, 'outlet_id' => $noPoint->id, 'no_outlet_location' => true, 'check_in_distance' => null,
            'check_in_latitude' => -7.4801234, 'check_in_longitude' => 112.4405678, 'check_in_accuracy' => 12,
            'check_in_at' => Carbon::parse('2026-11-19 09:00', self::TZ)->utc(),
        ]);
        // Kunjungan batal yang lebih baru tidak dipakai.
        Visit::factory()->cancelled()->create([
            'user_id' => $this->sales->id, 'outlet_id' => $noPoint->id, 'check_in_latitude' => -7.1, 'check_in_longitude' => 112.1,
            'check_in_at' => Carbon::parse('2026-11-20 09:00', self::TZ)->utc(),
        ]);

        $this->actingAs($this->master)->get(route('master.outlets.show', $noPoint))
            ->assertOk()
            ->assertSee('Titik usulan dari kunjungan terakhir')
            ->assertSee('-7.4801234, 112.4405678')
            ->assertSee('akurasi ±12 m')
            ->assertSee('Pakai titik ini')
            ->assertSee('https://www.google.com/maps?q='.rawurlencode('-7.4801234,112.4405678'), false);

        $this->actingAs($this->master)->patch(route('master.outlets.visit-location', $noPoint))
            ->assertRedirect(route('master.outlets.show', $noPoint))->assertSessionHas('success');

        $noPoint->refresh();
        $this->assertEqualsWithDelta(-7.4801234, (float) $noPoint->latitude, 0.0000001);
        $this->assertEqualsWithDelta(112.4405678, (float) $noPoint->longitude, 0.0000001);
        $this->assertSame($this->master->id, $noPoint->location_updated_by);
        $this->assertNotNull($noPoint->location_updated_at);

        // Sekarang sudah punya titik: usulan hilang & aksi ditolak (koordinat tidak berubah).
        $this->actingAs($this->master)->get(route('master.outlets.show', $noPoint))->assertDontSee('Titik usulan dari kunjungan terakhir');
        $this->actingAs($this->master)->patch(route('master.outlets.visit-location', $noPoint))->assertSessionHas('error');
        $this->assertEqualsWithDelta(-7.4801234, (float) $noPoint->refresh()->latitude, 0.0000001);

        // Hanya master.
        $this->actingAs($this->asm)->patch(route('master.outlets.visit-location', $noPoint))->assertForbidden();
    }
}
