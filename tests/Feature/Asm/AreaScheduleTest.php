<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Jadwal Area (ASM, read-only): batasan data (sales milik ASM di area ASM), filter tanggal/sales/
 * status, status Terlewat, akses. "Hari ini" = Jumat 20 Nov 2026 10:00 WIB.
 */
class AreaScheduleTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-11-20';

    private User $asm;

    private User $otherAsm;

    private Area $kota;

    private Area $lain;

    private User $andi;

    private User $budi;

    private User $foreignSales;

    private Outlet $o1;

    private Outlet $o2;

    private Outlet $oLain;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->lain = Area::factory()->create(['name' => 'Area Lain']);

        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        $this->otherAsm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->otherAsm->id, 'area_id' => $this->lain->id, 'start_date' => '2026-11-01', 'end_date' => null]);

        $this->andi = User::factory()->create(['name' => 'Andi', 'asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->budi = User::factory()->create(['name' => 'Budi', 'asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->foreignSales = User::factory()->create(['name' => 'Citra Asing', 'asm_id' => $this->otherAsm->id, 'area_id' => $this->kota->id]);

        $this->o1 = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id]);
        $this->o2 = Outlet::factory()->withoutLocation()->create(['name' => 'Toko Tanpa Titik', 'area_id' => $this->kota->id]);
        $this->oLain = Outlet::factory()->create(['name' => 'Toko Luar Area', 'area_id' => $this->lain->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function task(array $attributes = []): DailyTask
    {
        return DailyTask::factory()->create($attributes + [
            'task_date' => self::TODAY,
            'outlet_id' => $this->o1->id,
            'area_id' => $this->kota->id,
            'sales_id' => $this->andi->id,
            'asm_id' => $this->asm->id,
            'sequence' => 1,
        ]);
    }

    public function test_page_and_data_only_contain_own_sales_in_own_areas(): void
    {
        $own = $this->task(['status' => 'berjalan', 'checked_in_at' => Carbon::parse('2026-11-20 08:15', 'Asia/Jakarta')->utc()]);
        $this->task(['outlet_id' => $this->o2->id, 'sequence' => 2]);
        $this->task(['sales_id' => $this->foreignSales->id]);                                       // sales ASM lain
        $this->task(['outlet_id' => $this->oLain->id, 'area_id' => $this->lain->id, 'sequence' => 3]); // area bukan milik ASM

        $this->actingAs($this->asm)->get(route('asm.schedules.index'))
            ->assertOk()
            ->assertSee('Jadwal Area')
            ->assertSee('Atur di Mapping Task')
            ->assertSee(route('asm.mapping-tasks.index'), false)
            ->assertViewHas('payload', fn (array $p) => count($p['tasks']) === 2 && $p['stats']['total'] === 2 && $p['stats']['running'] === 1);

        $json = $this->actingAs($this->asm)->getJson(route('asm.schedules.data'))
            ->assertOk()
            ->assertJsonPath('is_today', true)
            ->assertJsonPath('stats.total', 2)
            ->assertJsonCount(2, 'tasks')
            ->assertJsonPath('tasks.0.id', $own->id)
            ->assertJsonPath('tasks.0.status', 'berjalan')
            ->assertJsonPath('tasks.0.checked_in', '08.15')
            ->assertJsonPath('tasks.0.sales.name', 'Andi')
            ->assertJsonPath('tasks.0.outlet.name', 'Toko Makmur Jaya')
            ->assertJsonPath('tasks.0.area.name', 'Kota Mojokerto')
            ->assertJsonPath('tasks.1.outlet.lat', null)
            ->json();

        $names = collect($json['tasks'])->pluck('outlet.name')->all();
        $this->assertNotContains('Toko Luar Area', $names);
        $this->assertNotContains('Citra Asing', collect($json['tasks'])->pluck('sales.name')->all());
    }

    public function test_data_has_no_n_plus_one(): void
    {
        foreach (range(1, 6) as $i) {
            $this->task(['outlet_id' => Outlet::factory()->create(['area_id' => $this->kota->id])->id, 'sequence' => $i]);
        }

        DB::enableQueryLog();
        $this->actingAs($this->asm)->getJson(route('asm.schedules.data'))->assertOk()->assertJsonCount(6, 'tasks');
        $taskQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "outlets"') || str_contains($q['query'], 'from "daily_tasks"'));
        $this->assertLessThanOrEqual(2, $taskQueries->count());
    }

    public function test_filters_by_date_sales_and_status_and_missed_for_past_dates(): void
    {
        $this->task(['task_date' => '2026-11-19']);                                        // dijadwalkan kemarin -> terlewat
        $this->task(['task_date' => '2026-11-19', 'outlet_id' => $this->o2->id, 'status' => 'selesai', 'sales_id' => $this->budi->id]);
        $this->task();                                                                     // hari ini, dijadwalkan

        // Tanggal: hanya task hari itu.
        $this->actingAs($this->asm)->getJson(route('asm.schedules.data', ['date' => '2026-11-19']))
            ->assertOk()
            ->assertJsonPath('is_past', true)
            ->assertJsonPath('stats.total', 2)
            ->assertJsonPath('stats.missed', 1)
            ->assertJsonPath('stats.done', 1);

        // Status terlewat.
        $this->actingAs($this->asm)->getJson(route('asm.schedules.data', ['date' => '2026-11-19', 'status' => 'terlewat']))
            ->assertJsonCount(1, 'tasks')
            ->assertJsonPath('tasks.0.status', 'terlewat')
            ->assertJsonPath('tasks.0.status_label', 'Terlewat');

        // Sales (statistik tetap seluruh tanggal).
        $this->actingAs($this->asm)->getJson(route('asm.schedules.data', ['date' => '2026-11-19', 'sales' => $this->budi->id]))
            ->assertJsonCount(1, 'tasks')
            ->assertJsonPath('tasks.0.sales.name', 'Budi')
            ->assertJsonPath('stats.total', 2);

        // Hari ini: belum lewat, status tetap dijadwalkan.
        $this->actingAs($this->asm)->getJson(route('asm.schedules.data'))
            ->assertJsonCount(1, 'tasks')
            ->assertJsonPath('tasks.0.status', 'dijadwalkan')
            ->assertJsonPath('stats.pending', 1)
            ->assertJsonPath('stats.missed', 0);

        // Filter tidak valid / sales ASM lain diabaikan.
        $this->actingAs($this->asm)->getJson(route('asm.schedules.data', ['date' => 'kemarin', 'sales' => $this->foreignSales->id, 'status' => 'x']))
            ->assertJsonPath('date', self::TODAY)
            ->assertJsonCount(1, 'tasks');

        // Halaman tanggal lewat: kartu Terlewat.
        $this->actingAs($this->asm)->get(route('asm.schedules.index', ['date' => '2026-11-19']))
            ->assertOk()->assertSee('Terlewat')->assertSee('Kamis, 19 November 2026');
    }

    public function test_empty_state_and_no_area_alert(): void
    {
        $this->actingAs($this->asm)->get(route('asm.schedules.index'))
            ->assertOk()->assertSee('Belum ada jadwal kunjungan pada Jumat, 20 November 2026.');

        $noArea = User::factory()->asm()->create(['area_id' => null]);
        $this->actingAs($noArea)->get(route('asm.schedules.index'))
            ->assertOk()->assertSee('Anda belum ditugaskan ke area mana pun. Hubungi Master.');
        $this->actingAs($noArea)->getJson(route('asm.schedules.data'))->assertOk()->assertJsonCount(0, 'tasks');
    }

    public function test_other_roles_forbidden_and_other_asm_sees_nothing_of_this_asm(): void
    {
        $this->task();

        foreach ([User::factory()->master()->create(), $this->andi, User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.schedules.index'))->assertForbidden();
            $this->actingAs($user)->getJson(route('asm.schedules.data'))->assertForbidden();
        }

        // ASM lain: tidak melihat task sales ASM ini (meski filter sales diisi).
        $this->actingAs($this->otherAsm)->getJson(route('asm.schedules.data', ['sales' => $this->andi->id]))
            ->assertOk()->assertJsonPath('stats.total', 0)->assertJsonCount(0, 'tasks');
    }
}
