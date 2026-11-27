<?php

namespace Tests\Feature\Master;

use App\Enums\DailyTaskStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DailyTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Area $kota;

    private Area $sooko;

    private string $today;

    private string $yesterday;

    protected function setUp(): void
    {
        parent::setUp();

        // Hari ini (WIB) dibekukan supaya hitungan "terlewat" pasti.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-12 09:00:00', 'Asia/Jakarta'));
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-12 09:00:00', 'Asia/Jakarta'));
        $this->today = '2026-11-12';
        $this->yesterday = '2026-11-11';

        $this->master = User::factory()->master()->create();
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function task(Area $area, array $attrs = [], ?User $sales = null): DailyTask
    {
        $outlet = Outlet::factory()->create(['area_id' => $area->id]);

        return DailyTask::factory()->create($attrs + [
            'outlet_id' => $outlet->id,
            'area_id' => $area->id,
            'sales_id' => ($sales ?? User::factory()->create(['area_id' => $area->id]))->id,
        ]);
    }

    private function summary(array $query = []): array
    {
        return $this->actingAs($this->master)->get(route('master.daily-tasks.index', $query))->assertOk()->viewData('summary');
    }

    private function ids(array $query): array
    {
        return $this->summary($query)['groups']->flatMap(fn ($g) => $g['tasks']->pluck('id'))->sort()->values()->all();
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_master_can_open_page(): void
    {
        $this->task($this->kota, ['notes' => 'Tawarkan promo']);

        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))
            ->assertOk()
            ->assertSee('Daily Task per Area')
            ->assertSee('Pantau task kunjungan yang dibuat ASM setiap hari.')
            ->assertSee('Kota Mojokerto')
            ->assertSee('Tawarkan promo')
            ->assertSee('Area tanpa task hari ini: Sooko.')
            ->assertDontSee('Tambah');
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))
            ->assertOk()
            ->assertSee('Belum ada task pada Kamis, 12 November 2026.')
            ->assertSee('Task dibuat oleh ASM lewat menu Mapping Task.');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get(route('master.daily-tasks.index'))
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Filter
    // ---------------------------------------------------------------------

    public function test_filters_date_area_sales_and_status(): void
    {
        $andi = User::factory()->create(['name' => 'Andi', 'area_id' => $this->kota->id]);
        $budi = User::factory()->create(['name' => 'Budi', 'area_id' => $this->sooko->id]);

        $a = $this->task($this->kota, [], $andi);
        $b = $this->task($this->kota, ['status' => 'selesai', 'checked_in_at' => now(), 'completed_at' => now()], $andi);
        $c = $this->task($this->sooko, ['status' => 'berjalan', 'checked_in_at' => now()], $budi);
        $old = $this->task($this->kota, ['task_date' => $this->yesterday], $andi);

        $this->assertSame([$a->id, $b->id, $c->id], $this->ids([]));
        $this->assertSame([$old->id], $this->ids(['date' => $this->yesterday]));
        $this->assertSame([$a->id, $b->id], $this->ids(['area' => $this->kota->id]));
        $this->assertSame([$c->id], $this->ids(['sales' => $budi->id]));
        $this->assertSame([$b->id], $this->ids(['status' => 'selesai']));
        $this->assertSame([$c->id], $this->ids(['status' => 'berjalan']));
        $this->assertSame([$a->id], $this->ids(['status' => 'dijadwalkan']));

        // Pilihan sales mengikuti area terpilih.
        $options = $this->actingAs($this->master)->get(route('master.daily-tasks.index', ['area' => $this->sooko->id]))->viewData('options');
        $this->assertSame([$budi->id], $options['sales']->pluck('id')->all());
    }

    public function test_asm_filter(): void
    {
        $asm = User::factory()->asm()->create();
        $mine = $this->task($this->kota, ['asm_id' => $asm->id]);
        $this->task($this->kota);

        $this->assertSame([$mine->id], $this->ids(['asm' => $asm->id]));
    }

    public function test_invalid_date_falls_back_to_today(): void
    {
        $this->assertSame($this->today, $this->summary(['date' => '2026-02-31'])['date']);
        $this->assertSame($this->today, $this->summary(['date' => 'kemarin'])['date']);
    }

    // ---------------------------------------------------------------------
    // Terlewat
    // ---------------------------------------------------------------------

    public function test_missed_is_computed_from_date_and_status(): void
    {
        $past = $this->task($this->kota, ['task_date' => $this->yesterday]);
        $pastDone = $this->task($this->kota, ['task_date' => $this->yesterday, 'status' => 'selesai']);
        $todayScheduled = $this->task($this->kota);

        $this->assertSame(DailyTaskStatus::Terlewat, $past->effective_status);
        $this->assertSame('Terlewat', $past->effective_status_label);
        $this->assertSame('dijadwalkan', $past->getRawOriginal('status'), 'terlewat tidak disimpan');
        $this->assertSame(DailyTaskStatus::Selesai, $pastDone->effective_status);
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $todayScheduled->effective_status);

        $this->assertSame([$past->id], DailyTask::effectiveStatus('terlewat')->pluck('id')->all());
        $this->assertSame([$todayScheduled->id], DailyTask::effectiveStatus('dijadwalkan')->pluck('id')->all());

        // Halaman: terlewat hanya untuk tanggal lalu, tidak untuk hari ini.
        $this->assertSame(1, $this->summary(['date' => $this->yesterday])['stats']['missed']);
        $this->assertSame(0, $this->summary([])['stats']['missed']);
        $this->assertSame([$past->id], $this->ids(['date' => $this->yesterday, 'status' => 'terlewat']));
        $this->assertSame([], $this->ids(['status' => 'terlewat']));
    }

    // ---------------------------------------------------------------------
    // Ringkasan
    // ---------------------------------------------------------------------

    public function test_summary_numbers(): void
    {
        $andi = User::factory()->create(['area_id' => $this->kota->id]);
        $budi = User::factory()->create(['area_id' => $this->sooko->id]);

        $this->task($this->kota, ['status' => 'selesai'], $andi);
        $this->task($this->kota, ['status' => 'selesai'], $andi);
        $this->task($this->kota, ['status' => 'berjalan'], $andi);
        $this->task($this->sooko, [], $budi);
        $this->task($this->sooko, ['status' => 'dibatalkan'], $budi);

        $summary = $this->summary();

        $this->assertSame(['total' => 5, 'sales' => 2, 'done' => 2, 'percent' => 40, 'pending' => 2, 'missed' => 0], $summary['stats']);
        $this->assertSame(5, $summary['taskCount']);
        $this->assertSame(2, $summary['areaCount']);

        $kota = $summary['groups']->firstWhere('area.id', $this->kota->id);
        $this->assertSame([2, 3, 67], [$kota['done'], $kota['total'], $kota['percent']]);

        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))
            ->assertSee('2/3 selesai')
            ->assertSee('40% dari total')
            ->assertSee('2 sales bertugas')
            ->assertSee('Menampilkan 5 task di 2 area');
    }

    public function test_tasks_sorted_by_sales_then_sequence(): void
    {
        $zaki = User::factory()->create(['name' => 'Zaki']);
        $ani = User::factory()->create(['name' => 'Ani']);
        $z1 = $this->task($this->kota, ['sequence' => 1], $zaki);
        $a2 = $this->task($this->kota, ['sequence' => 2], $ani);
        $a1 = $this->task($this->kota, ['sequence' => 1], $ani);

        $order = $this->summary()['groups']->first()['tasks']->pluck('id')->all();
        $this->assertSame([$a1->id, $a2->id, $z1->id], $order);
    }

    // ---------------------------------------------------------------------
    // Database & ASM per area
    // ---------------------------------------------------------------------

    public function test_unique_task_per_sales_outlet_date_is_enforced_by_database(): void
    {
        $task = $this->task($this->kota);

        $this->expectException(QueryException::class);

        DailyTask::create([
            'task_date' => $task->task_date,
            'area_id' => $task->area_id,
            'outlet_id' => $task->outlet_id,
            'sales_id' => $task->sales_id,
        ]);
    }

    public function test_same_outlet_on_other_date_or_other_sales_is_allowed(): void
    {
        $task = $this->task($this->kota);

        DailyTask::create(['task_date' => $this->yesterday, 'area_id' => $task->area_id, 'outlet_id' => $task->outlet_id, 'sales_id' => $task->sales_id]);
        DailyTask::create(['task_date' => $this->today, 'area_id' => $task->area_id, 'outlet_id' => $task->outlet_id, 'sales_id' => User::factory()->create()->id]);

        $this->assertSame(3, DailyTask::count());
        $this->assertSame($this->today, DailyTask::find($task->id)->getRawOriginal('task_date'));
    }

    public function test_asm_name_comes_from_rotation_running_on_selected_date(): void
    {
        $lama = User::factory()->asm()->create(['name' => 'Asm Lama']);
        $baru = User::factory()->asm()->create(['name' => 'Asm Baru']);
        AsmAreaRotation::factory()->create(['asm_id' => $lama->id, 'area_id' => $this->kota->id, 'start_date' => '2026-10-01', 'end_date' => '2026-11-11']);
        AsmAreaRotation::factory()->create(['asm_id' => $baru->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-12', 'end_date' => null]);

        $this->task($this->kota);
        $this->task($this->kota, ['task_date' => $this->yesterday]);
        $this->task($this->sooko);

        $today = $this->summary()['groups'];
        $this->assertSame('Asm Baru', $today->firstWhere('area.id', $this->kota->id)['asm']);
        $this->assertNull($today->firstWhere('area.id', $this->sooko->id)['asm']);

        $yesterday = $this->summary(['date' => $this->yesterday])['groups'];
        $this->assertSame('Asm Lama', $yesterday->firstWhere('area.id', $this->kota->id)['asm']);

        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))
            ->assertSee('ASM: Asm Baru')
            ->assertSee('ASM: Belum ada ASM');
    }

    public function test_page_avoids_n_plus_one(): void
    {
        foreach (range(1, 3) as $i) {
            $this->task($this->kota);
        }
        $this->actingAs($this->master)->get(route('master.daily-tasks.index'));

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))->assertOk();
        $few = count(\Illuminate\Support\Facades\DB::getQueryLog());

        foreach (range(1, 10) as $i) {
            $this->task($this->kota);
        }
        \Illuminate\Support\Facades\DB::flushQueryLog();
        $this->actingAs($this->master)->get(route('master.daily-tasks.index'))->assertOk();
        $many = count(\Illuminate\Support\Facades\DB::getQueryLog());

        $this->assertSame($few, $many, 'Jumlah query tidak boleh bertambah seiring jumlah task.');
    }

    public function test_sidebar_has_daily_task_menu(): void
    {
        $this->actingAs($this->master)->get(route('master.dashboard'))
            ->assertSeeInOrder(['Rotasi Area ASM', 'Daily Task per Area'])
            ->assertSee('href="'.route('master.daily-tasks.index').'"', false);
    }
}
