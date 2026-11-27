<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Services\TaskHistoryService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Riwayat Tugas (ASM): gabungan task + kunjungan di luar jadwal, filter, paginasi, batasan data,
 * akses detail kunjungan, akses role. "Hari ini" = Jumat 20 Nov 2026 10:00 WIB.
 */
class TaskHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $asm;

    private User $andi;

    private User $budi;

    private Area $kota;

    private Outlet $o1;

    private Outlet $o2;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asep ASM', 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->andi = User::factory()->create(['name' => 'Andi', 'asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->budi = User::factory()->create(['name' => 'Budi', 'asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->o1 = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id]);
        $this->o2 = Outlet::factory()->create(['name' => 'Toko Sentosa', 'area_id' => $this->kota->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function task(User $sales, string $date, array $attrs = []): DailyTask
    {
        return DailyTask::factory()->create($attrs + [
            'task_date' => $date, 'outlet_id' => $this->o1->id, 'area_id' => $this->kota->id, 'sales_id' => $sales->id, 'sequence' => 1,
        ]);
    }

    private function visit(User $user, string $at, array $attrs = []): Visit
    {
        return Visit::factory()->finished($attrs['result'] ?? 'ada_order')->create(array_diff_key($attrs, ['result' => 1]) + [
            'user_id' => $user->id, 'outlet_id' => $this->o1->id, 'area_id' => $this->kota->id,
            'check_in_at' => Carbon::parse($at, self::TZ)->utc(),
            'check_out_at' => Carbon::parse($at, self::TZ)->addMinutes(20)->utc(),
        ]);
    }

    /** @return array<string, mixed> */
    private function page(array $query = [])
    {
        return $this->actingAs($this->asm)->get(route('asm.task-history.index', $query))->assertOk();
    }

    public function test_merges_tasks_and_unplanned_visits_without_duplicates(): void
    {
        $done = $this->task($this->andi, '2026-11-19', ['status' => 'selesai']);
        $linked = $this->visit($this->andi, '2026-11-19 09:00', ['daily_task_id' => $done->id, 'check_in_distance' => 240, 'outside_radius' => true]);
        $this->task($this->budi, '2026-11-18');                                                        // terlewat
        $unplanned = $this->visit($this->asm, '2026-11-20 08:30', ['outlet_id' => $this->o2->id, 'result' => 'tidak_order']);
        $this->task($this->andi, '2026-11-10');                                                        // di luar 7 hari

        $response = $this->page();
        $groups = $response->viewData('groups');

        $this->assertSame(3, $response->viewData('total'));
        $this->assertSame(['2026-11-20', '2026-11-19', '2026-11-18'], $groups->pluck('date')->all());
        $this->assertSame(['Hari ini', 'Kemarin', 'Rabu, 18 Nov 2026'], $groups->pluck('label')->all());

        $items = $groups->flatMap(fn ($g) => $g['items']);
        $this->assertSame(['luar_jadwal', 'task', 'task'], $items->pluck('kind')->all());
        // Kunjungan tertaut hanya muncul sebagai task.
        $this->assertSame([$unplanned->id, $linked->id, null], $items->pluck('visit_id')->all());
        $this->assertSame(['Selesai', 'Selesai', 'Terlewat'], $items->pluck('status_label')->all());

        $stats = $response->viewData('stats');
        $this->assertSame(2, $stats['tasks']);
        $this->assertSame(50, $stats['percent']);
        $this->assertSame(1, $stats['missed']);
        $this->assertSame(1, $stats['unplanned']);
        $this->assertSame(20, $stats['avg_duration']);

        $response->assertSee('Riwayat Tugas')
            ->assertSee('Di luar jadwal')
            ->assertSee('Tidak order')
            ->assertSee('240 m')
            ->assertSee('Di luar radius')
            ->assertSee('1/1 task selesai')
            ->assertSee('0/1 task selesai')
            ->assertSee('50% selesai')
            ->assertSee('20 menit')
            ->assertSee(route('asm.visits.show', $linked), false)
            ->assertSee('Menampilkan 3 dari 3 item');
    }

    public function test_filters_actor_kind_status_result_and_period(): void
    {
        $this->task($this->andi, '2026-11-19', ['status' => 'selesai']);
        $this->task($this->budi, '2026-11-18');                                        // terlewat
        $this->task($this->budi, '2026-11-20', ['outlet_id' => $this->o2->id]);        // dijadwalkan
        $this->visit($this->asm, '2026-11-20 08:30', ['outlet_id' => $this->o2->id, 'result' => 'toko_tutup']);
        $this->task($this->andi, '2026-11-02', ['status' => 'selesai']);               // bulan ini, di luar 7 hari
        $this->task($this->andi, '2026-10-15');                                        // bulan lalu

        $total = fn (array $q) => $this->page($q)->viewData('total');

        $this->assertSame(4, $total([]));
        $this->assertSame(1, $total(['pelaku' => $this->asm->id]));
        $this->assertSame(2, $total(['pelaku' => $this->budi->id]));
        $this->assertSame(3, $total(['jenis' => 'task']));
        $this->assertSame(1, $total(['jenis' => 'luar_jadwal']));
        $this->assertSame(1, $total(['status' => 'terlewat']));
        $this->assertSame(1, $total(['status' => 'dijadwalkan']));
        $this->assertSame(2, $total(['status' => 'selesai']));                   // task selesai + kunjungan selesai
        $this->assertSame(1, $total(['hasil' => 'toko_tutup']));
        $this->assertSame(2, $total(['q' => 'Sentosa']));
        $this->assertSame(5, $total(['periode' => 'bulan_ini']));
        $this->assertSame(1, $total(['periode' => 'bulan_lalu']));
        $this->assertSame(2, $total(['periode' => 'custom', 'dari' => '2026-11-01', 'sampai' => '2026-11-18']));

        // Pelaku di luar tim diabaikan (kembali ke semua).
        $outsider = User::factory()->create();
        $this->assertSame(4, $total(['pelaku' => $outsider->id]));

        $this->page(['jenis' => 'task'])->assertSee('Hapus filter');
        $this->page(['periode' => 'bulan_lalu', 'status' => 'dibatalkan'])->assertSee('Tidak ada riwayat yang cocok dengan filter.');
        $this->page(['periode' => 'custom', 'dari' => '2026-09-01', 'sampai' => '2026-09-05'])->assertSee('Belum ada riwayat pada periode ini.');
    }

    public function test_pagination_total_is_correct(): void
    {
        foreach (range(1, 20) as $i) {
            $this->task($this->andi, '2026-11-1'.($i % 6 + 4), ['outlet_id' => Outlet::factory()->create(['area_id' => $this->kota->id])->id, 'sequence' => $i]);
        }
        foreach (range(1, 15) as $i) {
            $this->visit($this->budi, '2026-11-19 0'.($i % 9).':10');
        }

        $first = $this->page();
        $paginator = $first->viewData('paginator');
        $this->assertSame(35, $paginator->total());
        $this->assertSame(30, $paginator->count());
        $this->assertSame(2, $paginator->lastPage());
        $first->assertSee('Menampilkan 30 dari 35 item');

        $second = $this->page(['page' => 2, 'jenis' => '']);
        $this->assertSame(5, $second->viewData('paginator')->count());

        // Halaman 2 dengan filter: link paginasi membawa filter.
        $filtered = $this->page(['pelaku' => $this->andi->id]);
        $this->assertSame(20, $filtered->viewData('total'));

        // Tanpa N+1: jumlah query tetap kecil walau 30 item dimuat.
        DB::enableQueryLog();
        $this->page();
        $this->assertLessThan(25, count(DB::getQueryLog()));
    }

    public function test_asm_only_sees_self_and_own_sales(): void
    {
        $otherAsm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $otherAsm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $foreignSales = User::factory()->create(['name' => 'Citra Asing', 'asm_id' => $otherAsm->id, 'area_id' => $this->kota->id]);

        $this->task($this->andi, '2026-11-19');
        $this->task($foreignSales, '2026-11-19', ['outlet_id' => $this->o2->id]);
        $this->visit($otherAsm, '2026-11-19 09:00');
        // Area bukan milik ASM.
        $lain = Area::factory()->create();
        $this->task($this->andi, '2026-11-19', ['area_id' => $lain->id, 'outlet_id' => Outlet::factory()->create(['area_id' => $lain->id])->id]);

        $response = $this->page();
        $this->assertSame(1, $response->viewData('total'));
        $response->assertDontSee('Citra Asing');

        $this->actingAs($otherAsm)->get(route('asm.task-history.index'))->assertOk()->assertDontSee('Andi');
        $this->assertSame(2, $this->actingAs($otherAsm)->get(route('asm.task-history.index'))->viewData('total'));
    }

    public function test_asm_can_open_visit_detail_of_own_sales_only(): void
    {
        $own = $this->visit($this->andi, '2026-11-19 09:00');
        $otherAsm = User::factory()->asm()->create();
        $foreign = $this->visit(User::factory()->create(['asm_id' => $otherAsm->id]), '2026-11-19 09:00');

        $this->actingAs($this->asm)->get(route('asm.visits.show', $own))->assertOk()->assertSee('Andi (Sales)');
        $this->actingAs($this->asm)->get(route('asm.visits.show', $foreign))->assertNotFound();
    }

    public function test_other_roles_forbidden(): void
    {
        foreach ([User::factory()->master()->create(), $this->andi, User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.task-history.index'))->assertForbidden();
        }
    }

    public function test_default_period_is_last_seven_days(): void
    {
        $filters = $this->page()->viewData('filters');
        $this->assertSame(TaskHistoryService::DEFAULT_PERIOD, $filters['period']);
        $this->assertSame(['2026-11-14', '2026-11-20'], [$filters['from'], $filters['to']]);
        $this->page()->assertSee('Periode: 14–20 Nov 2026');
    }
}
