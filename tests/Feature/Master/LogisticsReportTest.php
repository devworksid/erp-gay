<?php

namespace Tests\Feature\Master;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LogisticsReportTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private User $logistik;

    private Area $kota;

    private Area $sooko;

    protected function setUp(): void
    {
        parent::setUp();

        // "Hari ini" = Jumat 20 Nov 2026 (WIB).
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->master = User::factory()->master()->create(['name' => 'Master Utama']);
        $this->logistik = User::factory()->logistik()->create(['name' => 'Budi Gudang']);
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** Mutasi lewat StockService, lalu tanggalnya digeser ($at = waktu WIB). */
    private function move(Product $p, Area $area, int $qty, StockMovementType $type, string $at = '2026-11-10 09:00', ?User $by = null, ?string $notes = null): StockMovement
    {
        $m = app(StockService::class)->apply($p, $area, $qty, $type, $notes, null, $by ?? $this->logistik);
        DB::table('stock_movements')->where('id', $m->id)->update([
            'created_at' => Carbon::parse($at, self::TZ)->utc()->format('Y-m-d H:i:s'),
        ]);

        return $m;
    }

    private function page(array $query = [])
    {
        return $this->actingAs($this->master)->get(route('master.logistics-report.index', $query))->assertOk();
    }

    /** @return list<string> nama produk di riwayat (halaman pertama) */
    private function historyNames(array $query = []): array
    {
        return collect($this->page($query)->viewData('history')['items']->items())
            ->map(fn (StockMovement $m) => $m->product->name.'|'.$m->type->value)
            ->all();
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_master_can_open_page(): void
    {
        $this->page()
            ->assertSee('Laporan Logistik')
            ->assertSee('Periode: 1–20 Nov 2026 · Semua area')
            ->assertSee('Rekap stok per area')
            ->assertSee('Riwayat mutasi stok')
            ->assertSee('Belum ada mutasi stok pada periode ini.')
            ->assertSee('Belum ada pengajuan SKU pada periode ini.')
            ->assertSee('Persetujuan SKU dan input stok dilakukan lewat halaman Approval.')
            ->assertSee(route('master.logistics-report.index'));
    }

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->state(['role' => $role, 'asm_id' => null])->create();

        $this->actingAs($user)->get(route('master.logistics-report.index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('master.logistics-report.index'))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------------
    // Kartu statistik
    // ---------------------------------------------------------------------

    public function test_stat_cards_follow_movement_data(): void
    {
        $a = Product::factory()->create(['name' => 'Air Mineral']);
        $b = Product::factory()->create(['name' => 'Kopi Sachet']);

        $this->move($a, $this->kota, 100, StockMovementType::StokMasuk);
        $this->move($a, $this->sooko, 50, StockMovementType::StokMasuk);
        $this->move($b, $this->kota, 1200, StockMovementType::StokMasuk);
        $this->move($a, $this->kota, -5, StockMovementType::Penyesuaian);
        $this->move($b, $this->kota, 2, StockMovementType::Penyesuaian);
        $this->move($a, $this->kota, -30, StockMovementType::Order);
        $this->move($b, $this->kota, -20, StockMovementType::KonsinyasiTitip);
        $this->move($b, $this->kota, 4, StockMovementType::KonsinyasiKembali);
        $this->move($a, $this->kota, 3, StockMovementType::Retur);
        // Di luar periode (bulan lalu).
        $this->move($a, $this->kota, 999, StockMovementType::StokMasuk, '2026-10-31 23:00');

        $response = $this->page();
        $stats = $response->viewData('summary')['stats'];

        $this->assertSame(1350, $stats['in_qty']);
        $this->assertSame(3, $stats['in_count']);
        $this->assertSame(2, $stats['in_skus']);
        $this->assertSame(2, $stats['adj_count']);
        $this->assertSame(-3, $stats['adj_qty']);
        $this->assertSame(50, $stats['out_qty']);

        $response->assertSee('1.350')
            ->assertSee('3 kali input · 2 SKU')
            ->assertSee('Bersih −3 unit')
            ->assertSee('Dari order dan konsinyasi');
    }

    public function test_stock_out_shows_zero_when_empty(): void
    {
        $stats = $this->page()->viewData('summary')['stats'];

        $this->assertSame(0, $stats['out_qty']);
        $this->assertSame(0, $stats['in_qty']);
    }

    // ---------------------------------------------------------------------
    // Filter periode & area
    // ---------------------------------------------------------------------

    public function test_period_filter_changes_results(): void
    {
        $p = Product::factory()->create(['name' => 'Air Mineral']);
        $this->move($p, $this->kota, 10, StockMovementType::StokMasuk, '2026-11-20 08:00');
        $this->move($p, $this->kota, 20, StockMovementType::StokMasuk, '2026-11-15 08:00');
        $this->move($p, $this->kota, 40, StockMovementType::StokMasuk, '2026-10-05 08:00');

        $in = fn (array $q) => $this->page($q)->viewData('summary')['stats']['in_qty'];

        $this->assertSame(10, $in(['periode' => 'hari_ini']));
        $this->assertSame(30, $in(['periode' => '7_hari']));
        $this->assertSame(30, $in([]));
        $this->assertSame(40, $in(['periode' => 'bulan_lalu']));
        $this->assertSame(60, $in(['periode' => 'custom', 'dari' => '2026-10-01', 'sampai' => '2026-11-15']));

        $this->page(['periode' => 'custom', 'dari' => '2026-10-01', 'sampai' => '2026-11-15'])
            ->assertSee('Periode: 1 Okt – 15 Nov 2026 · Semua area');
    }

    public function test_period_boundary_uses_jakarta_day(): void
    {
        $p = Product::factory()->create();
        // 00:30 WIB 20 Nov = 17:30 UTC 19 Nov -> tetap "hari ini".
        $this->move($p, $this->kota, 7, StockMovementType::StokMasuk, '2026-11-20 00:30');
        // 23:30 WIB 19 Nov -> bukan hari ini.
        $this->move($p, $this->kota, 5, StockMovementType::StokMasuk, '2026-11-19 23:30');

        $this->assertSame(7, $this->page(['periode' => 'hari_ini'])->viewData('summary')['stats']['in_qty']);
    }

    public function test_area_filter_changes_results(): void
    {
        $p = Product::factory()->create(['name' => 'Air Mineral']);
        $this->move($p, $this->kota, 10, StockMovementType::StokMasuk);
        $this->move($p, $this->sooko, 25, StockMovementType::StokMasuk);

        $response = $this->page(['area' => $this->sooko->id]);

        $this->assertSame(25, $response->viewData('summary')['stats']['in_qty']);
        $this->assertSame(['Sooko'], $response->viewData('summary')['areas']->pluck('area.name')->all());
        $this->assertCount(1, $response->viewData('history')['items']->items());
        $response->assertSee('Periode: 1–20 Nov 2026 · Sooko');
    }

    // ---------------------------------------------------------------------
    // Rekap per area
    // ---------------------------------------------------------------------

    public function test_area_recap_and_total_row(): void
    {
        $a = Product::factory()->create(['name' => 'Air Mineral', 'min_stock' => 10]);
        $b = Product::factory()->create(['name' => 'Kopi Sachet', 'min_stock' => 10]);
        Product::factory()->pending()->create(['name' => 'Belum disetujui']); // tidak dihitung menipis/habis

        $this->move($a, $this->kota, 100, StockMovementType::StokMasuk);
        $this->move($a, $this->kota, -4, StockMovementType::Penyesuaian);
        $this->move($a, $this->kota, -30, StockMovementType::Order);
        $this->move($a, $this->kota, 2, StockMovementType::Retur);
        $this->move($b, $this->kota, 8, StockMovementType::StokMasuk);       // kota: b menipis (8 <= 10)
        $this->move($a, $this->sooko, 5, StockMovementType::StokMasuk);      // sooko: a menipis, b habis
        $this->move($a, $this->sooko, -5, StockMovementType::KonsinyasiTitip); // sooko: a habis -> 2 habis

        $summary = $this->page()->viewData('summary');
        $rows = $summary['areas']->keyBy(fn ($r) => $r['area']->name);

        $this->assertSame(
            ['in' => 108, 'adjustment' => -4, 'out' => 30, 'net' => 76, 'stock' => 76, 'low' => 1, 'empty' => 0],
            collect($rows['Kota Mojokerto'])->except('area')->all(),
        );
        $this->assertSame(
            ['in' => 5, 'adjustment' => 0, 'out' => 5, 'net' => 0, 'stock' => 0, 'low' => 0, 'empty' => 2],
            collect($rows['Sooko'])->except('area')->all(),
        );
        $this->assertSame(
            ['in' => 113, 'adjustment' => -4, 'out' => 35, 'net' => 76, 'stock' => 76, 'low' => 1, 'empty' => 2],
            $summary['total'],
        );

        $this->page()->assertSee('Kota Mojokerto')->assertSee('+76')->assertSee('−4');
    }

    public function test_inactive_area_with_movements_is_listed(): void
    {
        $lama = Area::factory()->create(['name' => 'Area Lama']);
        $p = Product::factory()->create();
        $this->move($p, $lama, 12, StockMovementType::StokMasuk);
        $lama->update(['is_active' => false]);

        $rows = $this->page()->viewData('summary')['areas'];

        $this->assertContains('Area Lama', $rows->pluck('area.name')->all());
        $this->assertSame(12, $this->page()->viewData('summary')['total']['in']);
        $this->assertNotContains('Area Lama', $this->page()->viewData('areas')->pluck('name')->all());
    }

    // ---------------------------------------------------------------------
    // Riwayat mutasi: filter jenis, produk, pembuat
    // ---------------------------------------------------------------------

    public function test_history_filters(): void
    {
        $other = User::factory()->logistik()->create(['name' => 'Sari Gudang']);
        $a = Product::factory()->create(['name' => 'Air Mineral', 'sku' => 'AIR-001']);
        $b = Product::factory()->create(['name' => 'Kopi Sachet', 'sku' => 'KOP-001']);

        $this->move($a, $this->kota, 10, StockMovementType::StokMasuk, '2026-11-10 09:00');
        $this->move($b, $this->kota, 20, StockMovementType::StokMasuk, '2026-11-11 09:00', $other);
        $this->move($b, $this->kota, -3, StockMovementType::Penyesuaian, '2026-11-12 09:00', null, 'Barang rusak saat bongkar muat');

        // Terbaru dulu.
        $this->assertSame(['Kopi Sachet|penyesuaian', 'Kopi Sachet|stok_masuk', 'Air Mineral|stok_masuk'], $this->historyNames());

        $this->assertSame(['Kopi Sachet|penyesuaian'], $this->historyNames(['jenis' => 'penyesuaian']));
        $this->assertSame(['Air Mineral|stok_masuk'], $this->historyNames(['q' => 'air']));
        $this->assertSame(['Air Mineral|stok_masuk'], $this->historyNames(['q' => 'AIR-001']));
        $this->assertSame(['Air Mineral|stok_masuk'], $this->historyNames(['produk' => $a->id]));
        $this->assertSame(['Kopi Sachet|stok_masuk'], $this->historyNames(['oleh' => $other->id]));
        $this->assertSame(['Kopi Sachet|stok_masuk'], $this->historyNames(['oleh' => $other->id, 'jenis' => 'stok_masuk', 'q' => 'kopi']));

        // Nilai tidak valid diabaikan.
        $this->assertCount(3, $this->historyNames(['jenis' => 'hapus', 'oleh' => 'abc']));

        $this->page(['jenis' => 'penyesuaian'])
            ->assertSee('Menampilkan 1 dari 3 mutasi')
            ->assertSee('Hapus filter')
            ->assertSee('title="Barang rusak saat bongkar muat"', false)
            ->assertSee('−3');

        // Pilihan "Oleh" = user yang pernah membuat mutasi.
        $this->assertEqualsCanonicalizing(['Budi Gudang', 'Sari Gudang'], $this->page()->viewData('creators')->pluck('name')->all());
    }

    public function test_history_paginates_twenty(): void
    {
        $p = Product::factory()->create();
        for ($i = 1; $i <= 23; $i++) {
            $this->move($p, $this->kota, $i, StockMovementType::StokMasuk, '2026-11-10 09:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }

        $items = $this->page()->viewData('history')['items'];
        $this->assertSame(20, $items->count());
        $this->assertSame(23, $items->total());
        $this->assertSame(23, $items->first()->quantity);
        $this->assertCount(3, $this->page(['page' => 2])->viewData('history')['items']->items());
    }

    // ---------------------------------------------------------------------
    // Pengajuan SKU
    // ---------------------------------------------------------------------

    public function test_sku_submissions_only_from_logistik_users(): void
    {
        Product::factory()->pending()->create(['name' => 'SKU Menunggu', 'created_by' => $this->logistik->id, 'created_at' => now()->subDays(1)]);
        Product::factory()->create(['name' => 'SKU Disetujui', 'created_by' => $this->logistik->id, 'approved_by' => $this->master->id, 'created_at' => now()->subDays(2)]);
        Product::factory()->rejected('Foto buram')->create(['name' => 'SKU Ditolak', 'created_by' => $this->logistik->id, 'approved_by' => $this->master->id, 'approved_at' => now(), 'created_at' => now()->subDays(3)]);
        Product::factory()->create(['name' => 'Buatan Master', 'created_by' => $this->master->id]);
        Product::factory()->create(['name' => 'Tanpa Pembuat']);
        Product::factory()->pending()->create(['name' => 'Bulan Lalu', 'created_by' => $this->logistik->id, 'created_at' => '2026-10-15 03:00:00']);

        $response = $this->page();

        $this->assertSame(['SKU Menunggu', 'SKU Disetujui', 'SKU Ditolak'], $response->viewData('submissions')->pluck('name')->all());

        $stats = $response->viewData('summary')['stats'];
        $this->assertSame([3, 1, 1, 1], [$stats['submissions'], $stats['approved'], $stats['pending'], $stats['rejected']]);

        $response->assertSee('1 disetujui · 1 menunggu · 1 ditolak')
            ->assertSee('Foto buram')
            ->assertSee('Budi Gudang')
            ->assertSee('Lihat semua di halaman Produk')
            ->assertSee(route('master.products.index', ['approval' => 'pending']), false)
            ->assertDontSee('Buatan Master')
            ->assertDontSee('Bulan Lalu');
    }

    public function test_sku_submissions_limited_to_ten(): void
    {
        Product::factory()->count(12)->pending()->create(['created_by' => $this->logistik->id]);

        $response = $this->page();
        $this->assertCount(10, $response->viewData('submissions'));
        $this->assertSame(12, $response->viewData('summary')['stats']['submissions']);
    }

    // ---------------------------------------------------------------------
    // Query
    // ---------------------------------------------------------------------

    private function countQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->master)->get(route('master.logistics-report.index'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_query_count_does_not_grow_with_data(): void
    {
        $seed = function (int $n) {
            for ($i = 0; $i < $n; $i++) {
                $by = User::factory()->logistik()->create();
                $p = Product::factory()->pending()->create(['created_by' => $by->id]);
                $area = Area::factory()->create();
                $this->move($p, $area, 5, StockMovementType::StokMasuk, '2026-11-10 09:00', $by);
                $this->move($p, $this->kota, 3, StockMovementType::StokMasuk, '2026-11-11 09:00', $by);
            }
        };

        $seed(1);
        $this->countQueries(); // pemanasan: pengaturan aplikasi di-cache setelah request pertama
        $few = $this->countQueries();

        $seed(6);
        $this->assertSame($few, $this->countQueries());
        $this->assertLessThan(25, $few);
    }
}
