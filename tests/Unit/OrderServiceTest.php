<?php

namespace Tests\Unit;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OrderService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * OrderService: total & snapshot, stok tersedia (termasuk order pending), verify memotong stok &
 * mengubah status outlet, gagal atomik bila stok kurang. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $service;

    private Area $area;

    private User $asm;

    private User $sales;

    private Outlet $outlet;

    private Product $teh;

    private Product $kopi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->service = app(OrderService::class);
        $this->area = Area::factory()->create();
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->area->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->sales = User::factory()->withArea($this->area)->create(['asm_id' => $this->asm->id]);
        $this->outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'selling_price' => 48000, 'unit' => 'dus', 'unit_content' => 24]);
        $this->kopi = Product::factory()->create(['name' => 'Kopi Sachet', 'selling_price' => 12500, 'unit' => 'pcs', 'unit_content' => null]);
        $this->stock($this->teh, 10);
        $this->stock($this->kopi, 5);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function stock(Product $product, int $qty): void
    {
        app(StockService::class)->apply($product, $this->area, $qty, StockMovementType::StokMasuk);
    }

    private function qty(Product $product): int
    {
        return (int) ProductStock::where('product_id', $product->id)->where('area_id', $this->area->id)->value('quantity');
    }

    public function test_calculates_total_and_snapshots_price_and_unit(): void
    {
        $order = $this->service->create($this->sales, $this->outlet, [$this->teh->id => '3', $this->kopi->id => 2], notes: '  Kirim pagi  ');

        $this->assertSame(OrderStatus::MenungguVerifikasi, $order->status);
        $this->assertSame(OrderSource::Manual, $order->source);
        $this->assertSame('SO-20261120-0001', $order->number);
        $this->assertSame('2026-11-20', $order->order_date->toDateString());
        $this->assertSame($this->area->id, $order->area_id);
        $this->assertSame('Kirim pagi', $order->notes);
        $this->assertSame(3 * 48000 + 2 * 12500, $order->subtotal);
        $this->assertSame($order->subtotal, $order->total);

        $teh = $order->items->firstWhere('product_id', $this->teh->id);
        $this->assertSame([3, 'Dus isi 24', 48000, 144000], [$teh->quantity, $teh->unit, $teh->unit_price, $teh->line_total]);

        // Snapshot: harga produk berubah, item order tetap.
        $this->teh->update(['selling_price' => 60000]);
        $this->assertSame(48000, $teh->fresh()->unit_price);

        // Sales: stok belum dipotong.
        $this->assertSame(10, $this->qty($this->teh));
    }

    public function test_available_stock_subtracts_pending_orders(): void
    {
        $this->service->create($this->sales, $this->outlet, [$this->teh->id => 7]);
        $this->assertSame(3, $this->service->availableStock($this->area->id)[$this->teh->id]);

        try {
            $this->service->create($this->sales, $this->outlet, [$this->teh->id => 4]);
            $this->fail('Order melebihi stok tersedia seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Teh Botol', $e->errors()["items.{$this->teh->id}"][0]);
            $this->assertStringContainsString('tersedia 3', $e->errors()["items.{$this->teh->id}"][0]);
        }

        $this->service->create($this->sales, $this->outlet, [$this->teh->id => 3]);
        $this->assertSame(0, $this->service->availableStock($this->area->id)[$this->teh->id]);

        // Order dibatalkan melepas stok yang dipesan.
        $this->service->cancel(Order::orderBy('id')->first(), $this->sales, 'Outlet batal');
        $this->assertSame(7, $this->service->availableStock($this->area->id)[$this->teh->id]);
    }

    public function test_verify_deducts_stock_and_updates_outlet_status(): void
    {
        $this->assertSame(OutletOrderStatus::BelumOrder, $this->outlet->order_status);

        $first = $this->service->create($this->sales, $this->outlet, [$this->teh->id => 4, $this->kopi->id => 1]);
        $this->service->verify($first, $this->asm);

        $first->refresh();
        $this->assertSame(OrderStatus::Terverifikasi, $first->status);
        $this->assertSame($this->asm->id, $first->verified_by);
        $this->assertNotNull($first->verified_at);
        $this->assertSame([6, 4], [$this->qty($this->teh), $this->qty($this->kopi)]);
        $this->assertSame(OutletOrderStatus::Noo, $this->outlet->refresh()->order_status);

        $movement = StockMovement::where('type', StockMovementType::Order->value)->where('product_id', $this->teh->id)->sole();
        $this->assertSame([-4, 6, $first->getMorphClass(), $first->id], [$movement->quantity, $movement->balance_after, $movement->reference_type, $movement->reference_id]);

        // ASM: langsung terverifikasi; order kedua -> ROO.
        $second = $this->service->create($this->asm, $this->outlet, [$this->teh->id => 1]);
        $this->assertSame(OrderStatus::Terverifikasi, $second->status);
        $this->assertSame('SO-20261120-0002', $second->number);
        $this->assertSame(5, $this->qty($this->teh));
        $this->assertSame(OutletOrderStatus::Roo, $this->outlet->refresh()->order_status);
        $this->assertSame(2, $this->outlet->order_count);

        // Hanya dari menunggu_verifikasi.
        $this->expectException(ValidationException::class);
        $this->service->verify($second, $this->asm);
    }

    public function test_verify_fails_atomically_when_stock_is_short(): void
    {
        $order = $this->service->create($this->sales, $this->outlet, [$this->teh->id => 2, $this->kopi->id => 5]);
        // Stok kopi berkurang setelah order dibuat (mis. penyesuaian).
        app(StockService::class)->apply($this->kopi, $this->area, -3, StockMovementType::Penyesuaian);

        try {
            $this->service->verify($order, $this->asm);
            $this->fail('Verifikasi seharusnya gagal.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Kopi Sachet', $e->errors()['stock'][0]);
        }

        $this->assertSame(OrderStatus::MenungguVerifikasi, $order->refresh()->status);
        $this->assertSame([10, 2], [$this->qty($this->teh), $this->qty($this->kopi)], 'stok teh tidak ikut terpotong');
        $this->assertSame(0, StockMovement::where('type', StockMovementType::Order->value)->count());
        $this->assertSame(OutletOrderStatus::BelumOrder, $this->outlet->refresh()->order_status);
    }

    public function test_reject_and_cancel_only_from_pending(): void
    {
        $a = $this->service->create($this->sales, $this->outlet, [$this->teh->id => 1]);
        $b = $this->service->create($this->sales, $this->outlet, [$this->teh->id => 1]);

        $this->service->reject($a, $this->asm, 'Harga belum sesuai');
        $this->assertSame([OrderStatus::Ditolak, 'Harga belum sesuai'], [$a->refresh()->status, $a->rejection_note]);

        $this->service->cancel($b, $this->sales, 'Salah input');
        $this->assertSame([OrderStatus::Dibatalkan, $this->sales->id], [$b->refresh()->status, $b->cancelled_by]);

        $this->expectException(ValidationException::class);
        $this->service->cancel($a, $this->sales, 'lagi');
    }

    public function test_rejects_unapproved_inactive_product_and_invalid_qty(): void
    {
        $pending = Product::factory()->pending()->create();
        $inactive = Product::factory()->inactive()->create();
        $this->stock($pending, 10);
        $this->stock($inactive, 10);

        foreach ([[$pending->id => 1], [$inactive->id => 1], [$this->teh->id => 0], []] as $items) {
            try {
                $this->service->create($this->asm, $this->outlet, $items);
                $this->fail('Seharusnya ditolak: '.json_encode($items));
            } catch (ValidationException) {
                // ok
            }
        }

        $this->assertSame(0, Order::count());
    }
}
