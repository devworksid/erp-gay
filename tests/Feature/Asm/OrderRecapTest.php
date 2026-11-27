<?php

namespace Tests\Feature\Asm;

use App\Enums\OrderStatus;
use App\Enums\ProductApprovalStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderRecapTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private User $sales;
    private User $otherSales;
    private Area $area;
    private Area $otherArea;
    private Outlet $outlet;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup ASM dengan area
        $this->area = Area::factory()->create(['name' => 'Area ASM']);
        $this->otherArea = Area::factory()->create(['name' => 'Area Lain']);
        
        $this->asm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);

        // Setup Sales di area ASM
        $this->sales = User::factory()->create(['asm_id' => $this->asm->id]);
        
        // Setup Sales di area lain
        $this->otherSales = User::factory()->create();

        // Setup outlet
        $this->outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        // Setup produk dengan stok
        $this->product = Product::factory()->create([
            'approval_status' => ProductApprovalStatus::Approved,
            'is_active' => true,
            'selling_price' => 10000,
        ]);
        
        ProductStock::create([
            'product_id' => $this->product->id,
            'area_id' => $this->area->id,
            'quantity' => 100,
        ]);
    }

    public function test_asm_can_see_sales_orders_in_their_area(): void
    {
        $today = now()->toDateString();

        // Order Sales di area ASM
        $orderInArea = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
            'order_date' => $today,
        ]);

        // Order Sales di area lain
        $orderOutArea = Order::factory()->create([
            'created_by' => $this->otherSales->id,
            'area_id' => $this->otherArea->id,
            'status' => OrderStatus::MenungguVerifikasi,
            'order_date' => $today,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.order-recap.index'));

        $response->assertOk();
        $response->assertSeeText($orderInArea->number);
        $response->assertDontSeeText($orderOutArea->number);
    }

    public function test_asm_cannot_access_order_outside_their_area(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->otherSales->id,
            'area_id' => $this->otherArea->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.order-recap.show', $order));

        $response->assertNotFound();
    }

    public function test_asm_can_verify_sales_order(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
            'total' => 50000,
        ]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 10000,
            'line_total' => 50000,
        ]);

        $initialStock = ProductStock::where('product_id', $this->product->id)
            ->where('area_id', $this->area->id)
            ->value('quantity');

        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.verify', $order));

        $response->assertRedirect(route('asm.order-recap.show', $order));
        $response->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals(OrderStatus::Terverifikasi, $order->status);
        $this->assertEquals($this->asm->id, $order->verified_by);
        $this->assertNotNull($order->verified_at);

        // Stok berkurang
        $newStock = ProductStock::where('product_id', $this->product->id)
            ->where('area_id', $this->area->id)
            ->value('quantity');
        $this->assertEquals($initialStock - 5, $newStock);

        // Status outlet berubah
        $this->outlet->refresh();
        $this->assertGreaterThan(0, $this->outlet->order_count);
    }

    public function test_verify_order_twice_fails(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 10000,
            'line_total' => 50000,
        ]);

        // Verifikasi pertama
        $this->actingAs($this->asm)->post(route('asm.order-recap.verify', $order));

        $initialStock = ProductStock::where('product_id', $this->product->id)
            ->where('area_id', $this->area->id)
            ->value('quantity');

        // Verifikasi kedua harus gagal
        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.verify', $order));

        $response->assertRedirect();
        $response->assertSessionHasErrors();

        // Stok tidak berubah lagi
        $newStock = ProductStock::where('product_id', $this->product->id)
            ->where('area_id', $this->area->id)
            ->value('quantity');
        $this->assertEquals($initialStock, $newStock);
    }

    public function test_asm_can_reject_sales_order(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 10000,
            'line_total' => 50000,
        ]);

        $initialStock = ProductStock::where('product_id', $this->product->id)
            ->where('area_id', $this->area->id)
            ->value('quantity');

        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.reject', $order), [
            'note' => 'Stok tidak mencukupi untuk pengiriman hari ini.',
        ]);

        $response->assertRedirect(route('asm.order-recap.show', $order));
        $response->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals(OrderStatus::Ditolak, $order->status);
        $this->assertEquals($this->asm->id, $order->verified_by);
        $this->assertNotNull($order->verified_at);
        $this->assertEquals('Stok tidak mencukupi untuk pengiriman hari ini.', $order->rejection_note);

        // Stok tidak berubah
        $newStock = ProductStock::where('product_id', $this->product->id)
            ->where('area_id', $this->area->id)
            ->value('quantity');
        $this->assertEquals($initialStock, $newStock);
    }

    public function test_reject_without_note_fails(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.reject', $order), [
            'note' => '',
        ]);

        $response->assertSessionHasErrors(['note']);

        $order->refresh();
        $this->assertEquals(OrderStatus::MenungguVerifikasi, $order->status);
    }

    public function test_asm_can_bulk_verify_orders(): void
    {
        $order1 = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order1->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 10000,
            'line_total' => 50000,
        ]);

        $order2 = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order2->id,
            'product_id' => $this->product->id,
            'quantity' => 3,
            'unit_price' => 10000,
            'line_total' => 30000,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.verify-bulk'), [
            'orders' => [$order1->id, $order2->id],
        ]);

        $response->assertRedirect(route('asm.order-recap.index'));
        $response->assertSessionHas('success');

        $order1->refresh();
        $order2->refresh();

        $this->assertEquals(OrderStatus::Terverifikasi, $order1->status);
        $this->assertEquals(OrderStatus::Terverifikasi, $order2->status);
    }

    public function test_bulk_verify_skips_non_pending_orders(): void
    {
        $pendingOrder = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);
        OrderItem::factory()->create([
            'order_id' => $pendingOrder->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 10000,
            'line_total' => 50000,
        ]);

        $verifiedOrder = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::Terverifikasi,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.verify-bulk'), [
            'orders' => [$pendingOrder->id, $verifiedOrder->id],
        ]);

        $response->assertRedirect(route('asm.order-recap.index'));
        $response->assertSessionHas('success');

        $pendingOrder->refresh();
        $verifiedOrder->refresh();

        $this->assertEquals(OrderStatus::Terverifikasi, $pendingOrder->status);
        $this->assertEquals(OrderStatus::Terverifikasi, $verifiedOrder->status); // Tetap terverifikasi
    }

    public function test_non_asm_cannot_access_recap(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);

        // Sales tidak bisa akses
        $response = $this->actingAs($this->sales)->get(route('asm.order-recap.index'));
        $response->assertForbidden();

        $response = $this->actingAs($this->sales)->get(route('asm.order-recap.show', $order));
        $response->assertForbidden();

        // Master tidak bisa akses (karena route hanya untuk ASM)
        $master = User::factory()->master()->create();
        $response = $this->actingAs($master)->get(route('asm.order-recap.index'));
        $response->assertForbidden();
    }

    public function test_asm_cannot_see_own_orders_in_recap(): void
    {
        $today = now()->toDateString();

        // Order yang dibuat ASM sendiri (langsung terverifikasi)
        $asmOrder = Order::factory()->create([
            'created_by' => $this->asm->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::Terverifikasi,
            'order_date' => $today,
        ]);

        // Order Sales (menunggu verifikasi)
        $salesOrder = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
            'order_date' => $today,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.order-recap.index'));

        $response->assertOk();
        $response->assertSeeText($salesOrder->number);
        $response->assertDontSeeText($asmOrder->number);
    }

    public function test_verify_with_insufficient_stock_fails(): void
    {
        $order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
        ]);

        // Order dengan qty melebihi stok
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 150, // Stok hanya 100
            'unit_price' => 10000,
            'line_total' => 1500000,
        ]);

        $response = $this->actingAs($this->asm)->post(route('asm.order-recap.verify', $order));

        $response->assertRedirect();
        $response->assertSessionHasErrors();

        $order->refresh();
        $this->assertEquals(OrderStatus::MenungguVerifikasi, $order->status);
    }
}
