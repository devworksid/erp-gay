<?php

namespace Tests\Unit;

use App\Models\Area;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductTrendService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductTrendServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_empty_without_verified_orders(): void
    {
        $this->assertTrue(Schema::hasTable('order_items'));
        $service = new ProductTrendService();

        $this->assertTrue($service->sold(CarbonImmutable::now()->subDays(29), CarbonImmutable::now())->isEmpty());
        $this->assertTrue($service->ranking(30)->isEmpty());
        $this->assertNotNull($service->soldQuery(CarbonImmutable::now()->subDays(29), CarbonImmutable::now()));
        $this->assertFalse($service->hasData());
    }

    public function test_trend_calculation(): void
    {
        $this->assertSame(['current' => 112, 'previous' => 100, 'trend' => 'naik', 'percent' => 12], ProductTrendService::trend(112, 100));
        $this->assertSame('turun', ProductTrendService::trend(70, 100)['trend']);
        $this->assertSame('stabil', ProductTrendService::trend(102, 100)['trend']);
        $this->assertSame(['current' => 5, 'previous' => 0, 'trend' => 'naik', 'percent' => null], ProductTrendService::trend(5, 0));
        $this->assertSame('stabil', ProductTrendService::trend(0, 0)['trend']);

        $this->assertSame(['label' => 'Naik', 'text' => '+12%', 'class' => 'text-emerald-700 dark:text-emerald-400'], ProductTrendService::present(ProductTrendService::trend(112, 100)));
        $this->assertSame('-30%', ProductTrendService::present(ProductTrendService::trend(70, 100))['text']);
    }

    public function test_periods_are_two_consecutive_windows(): void
    {
        [$from, $to, $prevFrom, $prevTo] = (new ProductTrendService())->periods(30);

        $this->assertSame(29, (int) $from->diffInDays($to));
        $this->assertSame(29, (int) $prevFrom->diffInDays($prevTo));
        $this->assertSame($from->subDay()->toDateString(), $prevTo->toDateString());
    }

    /** Order dengan satu item; tanggal = 20 Nov 2026 dikurangi $daysAgo. */
    private function sell(Outlet $outlet, Product $product, int $qty, int $daysAgo, string $status = 'terverifikasi'): void
    {
        static $seq = 0;
        $order = Order::create([
            'number' => 'SO-TEST-'.(++$seq), 'outlet_id' => $outlet->id, 'area_id' => $outlet->area_id,
            'created_by' => User::factory()->create()->id, 'source' => 'manual', 'status' => $status,
            'order_date' => CarbonImmutable::parse('2026-11-20')->subDays($daysAgo)->toDateString(),
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $qty, 'unit' => 'Dus', 'unit_price' => 1000, 'line_total' => $qty * 1000]);
    }

    public function test_sold_and_ranking_from_verified_orders_with_area_filter(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00', 'Asia/Jakarta'));

        $kota = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        $lain = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        [$naik, $turun, $stabil, $baru] = Product::factory()->count(4)->create()->all();

        $this->sell($kota, $stabil, 1, 0, 'menunggu_verifikasi');
        $this->assertFalse((new ProductTrendService())->hasData(), 'order belum terverifikasi tidak dihitung');

        $this->sell($kota, $naik, 112, 3);           // 30 hari ini
        $this->sell($kota, $naik, 100, 40);          // 30 hari sebelumnya -> +12%
        $this->sell($kota, $turun, 7, 5);
        $this->sell($kota, $turun, 10, 35);          // -30%
        $this->sell($kota, $stabil, 102, 1);
        $this->sell($kota, $stabil, 100, 31);        // +2% -> stabil
        $this->sell($lain, $baru, 9, 0);             // area lain, tanpa pembanding -> naik
        $this->sell($kota, $turun, 500, 2, 'dibatalkan');
        $this->sell($kota, $turun, 500, 2, 'ditolak');
        $this->sell($kota, $naik, 999, 70);          // di luar 2 periode

        $service = new ProductTrendService();
        $this->assertTrue($service->hasData());

        $ranking = $service->ranking(30);
        $this->assertSame([$naik->id, $stabil->id, $baru->id, $turun->id], $ranking->keys()->all());
        $this->assertSame(['current' => 112, 'previous' => 100, 'trend' => 'naik', 'percent' => 12], $ranking[$naik->id]);
        $this->assertSame(['current' => 7, 'previous' => 10, 'trend' => 'turun', 'percent' => -30], $ranking[$turun->id]);
        $this->assertSame('stabil', $ranking[$stabil->id]['trend']);
        $this->assertSame(['current' => 9, 'previous' => 0, 'trend' => 'naik', 'percent' => null], $ranking[$baru->id]);

        // Filter area (int & list).
        $this->assertFalse($service->ranking(30, $kota->area_id)->has($baru->id));
        $this->assertSame([$baru->id], $service->ranking(30, [$lain->area_id])->keys()->all());

        // sold(): rentang tanggal inklusif.
        $today = CarbonImmutable::parse('2026-11-20');
        $this->assertSame([$naik->id => 112, $turun->id => 7], $service->sold($today->subDays(5), $today->subDays(3))->sortKeys()->all());
        $this->assertSame([], $service->sold($today->subDays(5), $today->subDays(3), $lain->area_id)->all());

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }
}
