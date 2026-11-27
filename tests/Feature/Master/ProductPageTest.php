<?php

namespace Tests\Feature\Master;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductPageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Area $kota;

    private Area $sooko;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
    }

    private function stock(Product $p, Area $area, int $qty): void
    {
        app(StockService::class)->apply($p, $area, $qty, StockMovementType::StokMasuk);
    }

    private function index(array $query = [])
    {
        return $this->actingAs($this->master)->get(route('master.products.index', $query))->assertOk();
    }

    private function names(array $query = []): array
    {
        return collect($this->index($query)->viewData('products')->items())->pluck('name')->all();
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_master_can_open_index_and_detail(): void
    {
        $p = Product::factory()->create(['name' => 'Air Mineral 600 ml', 'selling_price' => 52000, 'description' => 'Isi 24 botol']);
        $this->stock($p, $this->kota, 40);

        $this->index()
            ->assertSee('Produk ditambahkan oleh Logistik dan disetujui Master.')
            ->assertSee('Air Mineral 600 ml')
            ->assertSee('Rp 52.000')
            ->assertSee('Data tren muncul setelah ada order terverifikasi.')
            ->assertSee('Terlaris (belum ada data)')
            ->assertDontSee('Tambah');

        $this->actingAs($this->master)->get(route('master.products.show', $p))
            ->assertOk()
            ->assertSee('Air Mineral 600 ml')
            ->assertSee($p->sku)
            ->assertSee('Stok per area')
            ->assertSee('Kota Mojokerto')
            ->assertSee('Stok masuk')
            ->assertSee('+40')
            ->assertSee('Data tren muncul setelah ada order terverifikasi.');
    }

    public function test_empty_state(): void
    {
        $this->index()
            ->assertSee('Belum ada produk.')
            ->assertSee('Produk ditambahkan oleh Logistik lewat menu Input SKU.');
    }

    public function test_detail_without_movements(): void
    {
        $p = Product::factory()->pending()->create();

        $this->actingAs($this->master)->get(route('master.products.show', $p))
            ->assertOk()
            ->assertSee('Belum ada mutasi stok.')
            ->assertSee('Menunggu approval Master');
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
        $p = Product::factory()->create();
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('master.products.index'))->assertForbidden();
        $this->actingAs($user)->get(route('master.products.show', $p))->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Stok & filter
    // ---------------------------------------------------------------------

    public function test_area_filter_changes_stock_numbers(): void
    {
        $p = Product::factory()->create(['min_stock' => 10]);
        $this->stock($p, $this->kota, 30);
        $this->stock($p, $this->sooko, 5);

        $total = $this->index()->viewData('products')->first();
        $this->assertSame(35, (int) $total->stock_qty);

        $kota = $this->index(['area' => $this->kota->id])->viewData('products')->first();
        $this->assertSame(30, (int) $kota->stock_qty);

        $sooko = $this->index(['area' => $this->sooko->id])->viewData('products')->first();
        $this->assertSame(5, (int) $sooko->stock_qty);
    }

    public function test_stock_status_filter_and_stats_follow_area(): void
    {
        $aman = Product::factory()->create(['name' => 'Aman', 'min_stock' => 10]);
        $tipis = Product::factory()->create(['name' => 'Tipis', 'min_stock' => 10]);
        Product::factory()->create(['name' => 'Kosong', 'min_stock' => 10]); // tanpa stok sama sekali
        $this->stock($aman, $this->kota, 50);
        $this->stock($tipis, $this->kota, 8);
        $this->stock($tipis, $this->sooko, 40); // total 48 -> aman bila semua area

        // Satu area: stok area itu.
        $this->assertSame(['Aman'], $this->names(['stock' => 'aman', 'area' => $this->kota->id]));
        $this->assertSame(['Tipis'], $this->names(['stock' => 'menipis', 'area' => $this->kota->id]));
        $this->assertSame(['Kosong'], $this->names(['stock' => 'habis', 'area' => $this->kota->id]));
        $this->assertSame(['Aman', 'Kosong'], $this->names(['stock' => 'habis', 'area' => $this->sooko->id]));

        $stats = $this->index(['area' => $this->kota->id])->viewData('stats');
        $this->assertSame(['active' => 3, 'categories' => $stats['categories'], 'low' => 1, 'out' => 1, 'pending' => 0], $stats);

        // Semua area: status terburuk di area aktif. "Aman" (50 + 0) habis di Sooko,
        // "Tipis" (8 + 40, total 48) menipis di Kota -> tidak tersembunyi oleh total.
        $this->assertSame([], $this->names(['stock' => 'aman']));
        $this->assertSame(['Tipis'], $this->names(['stock' => 'menipis']));
        $this->assertSame(['Aman', 'Kosong'], $this->names(['stock' => 'habis']));
        $all = $this->index()->viewData('stats');
        $this->assertSame([1, 2], [$all['low'], $all['out']]);
        $this->index()->assertSee('di 1 area')->assertSee('di 2 area');

        // Area nonaktif tidak ikut dihitung.
        $this->sooko->update(['is_active' => false]);
        $this->assertSame(['Aman'], $this->names(['stock' => 'aman']));
    }

    public function test_approval_and_active_filters(): void
    {
        Product::factory()->create(['name' => 'Setuju']);
        Product::factory()->inactive()->create(['name' => 'Nonaktif']);
        Product::factory()->pending()->create(['name' => 'Tunggu']);
        Product::factory()->rejected()->create(['name' => 'Tolak']);

        $this->assertSame(['Nonaktif', 'Setuju'], $this->names()); // default: disetujui
        $this->assertSame(['Tunggu'], $this->names(['approval' => 'pending']));
        $this->assertSame(['Tolak'], $this->names(['approval' => 'rejected']));
        $this->assertSame(['Nonaktif', 'Setuju', 'Tolak', 'Tunggu'], $this->names(['approval' => 'semua']));
        $this->assertSame(['Setuju'], $this->names(['aktif' => 'aktif']));
        $this->assertSame(1, $this->index()->viewData('stats')['pending']);
    }

    public function test_search_category_and_sort(): void
    {
        $a = Product::factory()->create(['name' => 'Kecap Manis', 'category' => 'Bumbu', 'barcode' => '8991234567890', 'min_stock' => 0]);
        $b = Product::factory()->create(['name' => 'Air Mineral', 'category' => 'Minuman', 'min_stock' => 0]);
        $this->stock($a, $this->kota, 3);
        $this->stock($b, $this->kota, 9);

        $this->assertSame(['Kecap Manis'], $this->names(['q' => '899123']));
        $this->assertSame(['Kecap Manis'], $this->names(['q' => $a->sku]));
        $this->assertSame(['Air Mineral'], $this->names(['category' => 'Minuman']));
        $this->assertSame(['Air Mineral', 'Kecap Manis'], $this->names(['sort' => 'name']));
        $this->assertSame(['Kecap Manis', 'Air Mineral'], $this->names(['sort' => 'stock_asc']));
        // Terlaris tanpa data tren -> kembali ke urutan nama.
        $this->assertSame('name', $this->index(['sort' => 'best'])->viewData('filters')['sort']);
    }

    public function test_detail_lists_all_active_areas_with_status(): void
    {
        $p = Product::factory()->create(['min_stock' => 10]);
        $this->stock($p, $this->kota, 6);

        $rows = $this->actingAs($this->master)->get(route('master.products.show', $p))->viewData('stockRows');

        $this->assertSame(['Kota Mojokerto' => 'menipis', 'Sooko' => 'habis'], $rows->mapWithKeys(fn ($r) => [$r['area']->name => $r['status']->value])->all());
    }

    public function test_index_has_no_n_plus_one(): void
    {
        $make = function (int $n) {
            foreach (range(1, $n) as $i) {
                $this->stock(Product::factory()->create(), $this->kota, 5);
            }
        };
        $make(2);
        $this->index();

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->index();
        $few = count(\Illuminate\Support\Facades\DB::getQueryLog());
        $make(8);
        \Illuminate\Support\Facades\DB::flushQueryLog();
        $this->index();
        $this->assertSame($few, count(\Illuminate\Support\Facades\DB::getQueryLog()));
    }

    /**
     * Tren dari order terverifikasi (ProductTrendService::soldQuery): order dibatalkan / belum
     * diverifikasi tidak dihitung.
     */
    public function test_trend_views_work_once_orders_exist(): void
    {
        $outlet = \App\Models\Outlet::factory()->create(['area_id' => $this->kota->id]);
        $sales = \App\Models\User::factory()->create(['area_id' => $this->kota->id]);
        $seq = 0;

        $laris = Product::factory()->create(['name' => 'Laris']);
        $sepi = Product::factory()->create(['name' => 'Sepi']);
        Product::factory()->create(['name' => 'Kosong']);

        $order = function (int $daysAgo, string $status = 'terverifikasi') use ($outlet, $sales, &$seq) {
            return \Illuminate\Support\Facades\DB::table('orders')->insertGetId([
                'number' => 'SO-TEST-'.(++$seq), 'area_id' => $this->kota->id, 'outlet_id' => $outlet->id, 'created_by' => $sales->id,
                'source' => 'manual', 'status' => $status, 'order_date' => now('Asia/Jakarta')->subDays($daysAgo)->toDateString(),
            ]);
        };
        $item = fn (int $orderId, Product $p, int $qty) => \Illuminate\Support\Facades\DB::table('order_items')->insert([
            'order_id' => $orderId, 'product_id' => $p->id, 'quantity' => $qty, 'unit' => 'Dus', 'unit_price' => 1000, 'line_total' => $qty * 1000,
        ]);

        $item($order(3), $laris, 112);      // periode ini
        $item($order(40), $laris, 100);     // periode sebelumnya -> naik 12%
        $item($order(5), $sepi, 7);
        $item($order(35), $sepi, 10);       // turun 30%
        $item($order(2, 'dibatalkan'), $sepi, 500); // tidak dihitung
        $item($order(2, 'menunggu_verifikasi'), $sepi, 500); // belum diverifikasi: tidak dihitung

        $response = $this->index(['sort' => 'best']);

        $this->assertTrue($response->viewData('hasTrend'));
        $this->assertSame('best', $response->viewData('filters')['sort']);
        $this->assertSame(['Laris', 'Sepi', 'Kosong'], collect($response->viewData('products')->items())->pluck('name')->all());
        $this->assertSame(['Laris', 'Sepi'], $response->viewData('trendCard')['best']->pluck('product.name')->all());
        $this->assertSame('Kosong', $response->viewData('trendCard')['worst']->first()['product']->name);
        $response->assertSee('+12%')->assertSee('-30%')->assertDontSee('Data tren muncul setelah ada order terverifikasi.');

        $this->assertSame(['Kosong', 'Sepi', 'Laris'], collect($this->index(['sort' => 'worst'])->viewData('products')->items())->pluck('name')->all());

        $this->actingAs($this->master)->get(route('master.products.show', $laris))
            ->assertOk()->assertSee('Terjual 30 hari')->assertSee('+12%');
    }

    public function test_sidebar_links_to_products(): void
    {
        $this->actingAs($this->master)->get(route('master.dashboard'))
            ->assertSee('href="'.route('master.products.index').'"', false);
    }
}
