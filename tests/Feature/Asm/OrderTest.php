<?php

namespace Tests\Feature\Asm;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\VisitResult;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use App\Services\OrderService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order (ASM): order manual, Take Order, stok, akses, nomor, halaman. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private Area $kota;

    private Outlet $outlet;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id]);
        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'selling_price' => 48000]);
        app(StockService::class)->apply($this->teh, $this->kota, 10, StockMovementType::StokMasuk);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function store(array $items, ?Outlet $outlet = null, array $extra = [], ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->asm)
            ->from(route('asm.orders.create.form', $outlet))
            ->post(route('asm.orders.store', $outlet), ['items' => $items] + $extra);
    }

    private function stockQty(): int
    {
        return (int) ProductStock::where('product_id', $this->teh->id)->where('area_id', $this->kota->id)->value('quantity');
    }

    public function test_asm_manual_order_is_verified_and_outlet_becomes_noo_then_roo(): void
    {
        $this->actingAs($this->asm)->get(route('asm.orders.create'))->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->asm)->get(route('asm.orders.create.form', $this->outlet))
            ->assertOk()->assertSee('Teh Botol', false)->assertSee('Simpan Order')->assertDontSee('Order dari kunjungan');

        $response = $this->store([$this->teh->id => 3], extra: ['notes' => 'Kirim pagi']);

        $order = Order::sole();
        $response->assertRedirect(route('asm.orders.show', $order))
            ->assertSessionHas('success', 'Order SO-20261120-0001 berhasil dibuat dan langsung terverifikasi.');

        $this->assertSame(OrderStatus::Terverifikasi, $order->status);
        $this->assertSame(OrderSource::Manual, $order->source);
        $this->assertSame([$this->asm->id, $this->asm->id], [$order->created_by, $order->verified_by]);
        $this->assertSame(144000, $order->total);
        $this->assertSame(7, $this->stockQty());
        $this->assertSame(OutletOrderStatus::Noo, $this->outlet->refresh()->order_status);

        $this->store([$this->teh->id => 1])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->stockQty());
        $this->assertSame(OutletOrderStatus::Roo, $this->outlet->refresh()->order_status);

        // Detail & riwayat.
        $this->actingAs($this->asm)->get(route('asm.orders.show', $order))
            ->assertOk()->assertSee('SO-20261120-0001')->assertSee('Terverifikasi')->assertSee('Belum bayar')
            ->assertSee('Rp 144.000')->assertDontSee('Batalkan order');
        $this->actingAs($this->asm)->get(route('asm.orders.index'))
            ->assertOk()->assertSee('SO-20261120-0001')->assertSee('SO-20261120-0002')->assertSee('Rp 192.000');
        $this->actingAs($this->asm)->get(route('asm.orders.index', ['q' => '0002']))
            ->assertOk()->assertSee('SO-20261120-0002')->assertDontSee('SO-20261120-0001');
    }

    public function test_take_order_links_running_visit_and_sets_result(): void
    {
        $visit = Visit::factory()->create(['user_id' => $this->asm->id, 'outlet_id' => $this->outlet->id]);

        $this->actingAs($this->asm)->get(route('asm.visits.index'))->assertOk()->assertSee('Take Order');
        $this->actingAs($this->asm)->get(route('asm.visits.take-order', $visit))
            ->assertRedirect(route('asm.orders.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]));
        $this->actingAs($this->asm)->get(route('asm.orders.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]))
            ->assertOk()->assertSee('Order dari kunjungan 10.00');

        $this->store([$this->teh->id => 2], extra: ['visit_id' => $visit->id])->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertSame([OrderSource::Kunjungan, $visit->id], [$order->source, $order->visit_id]);
        $this->assertSame(VisitResult::AdaOrder, $visit->refresh()->result);

        $this->actingAs($this->asm)->get(route('asm.visits.index'))->assertOk()->assertSee('SO-20261120-0001')->assertSee('Rp 96.000');
        $this->actingAs($this->asm)->get(route('asm.visits.report', $visit))->assertOk()->assertSee('SO-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.orders.show', $order))->assertOk()->assertSee('Kembali ke kunjungan');
        $this->actingAs($this->asm)->get(route('asm.visits.show', $visit))->assertOk()->assertSee('SO-20261120-0001');

        // Kunjungan selesai / milik orang lain.
        $visit->update(['status' => 'selesai', 'check_out_at' => now()]);
        $this->actingAs($this->asm)->get(route('asm.visits.take-order', $visit))->assertRedirect(route('asm.visits.show', $visit));
        $this->store([$this->teh->id => 1], extra: ['visit_id' => $visit->id])->assertSessionHasErrors('visit');

        $other = Visit::factory()->create(['outlet_id' => $this->outlet->id]);
        $this->actingAs($this->asm)->get(route('asm.visits.take-order', $other))->assertNotFound();
        $this->store([$this->teh->id => 1], extra: ['visit_id' => $other->id])->assertNotFound();
        $this->assertSame(1, Order::count());
    }

    public function test_quantity_above_available_stock_is_rejected(): void
    {
        $this->store([$this->teh->id => 11])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->store([$this->teh->id => 0])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->store([])->assertSessionHasErrors('items');

        // Order sales yang menunggu verifikasi mengurangi stok tersedia.
        $sales = User::factory()->withArea($this->kota)->create(['asm_id' => $this->asm->id]);
        app(OrderService::class)->create($sales, $this->outlet, [$this->teh->id => 8]);
        $this->store([$this->teh->id => 3])->assertSessionHasErrors("items.{$this->teh->id}");

        $this->assertSame(1, Order::count());
        $this->assertSame(10, $this->stockQty());
    }

    public function test_unapproved_product_is_rejected(): void
    {
        $pending = Product::factory()->pending()->create(['name' => 'Produk Baru']);
        app(StockService::class)->apply($pending, $this->kota, 10, StockMovementType::StokMasuk);

        $this->actingAs($this->asm)->get(route('asm.orders.create.form', $this->outlet))->assertOk()->assertDontSee('Produk Baru');
        $this->store([$pending->id => 1])->assertSessionHasErrors("items.{$pending->id}");
        $this->assertSame(0, Order::count());
    }

    public function test_outlet_outside_area_is_404(): void
    {
        $outside = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        $inactive = Outlet::factory()->create(['area_id' => $this->kota->id, 'is_active' => false]);

        foreach ([$outside, $inactive] as $outlet) {
            $this->actingAs($this->asm)->get(route('asm.orders.create.form', $outlet))->assertNotFound();
            $this->store([$this->teh->id => 1], $outlet)->assertNotFound();
        }
        $this->assertSame(0, Order::count());
    }

    public function test_order_of_other_user_is_404(): void
    {
        $otherAsm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $otherAsm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $sales = User::factory()->withArea($this->kota)->create(['asm_id' => $otherAsm->id]);
        $order = app(OrderService::class)->create($sales, $this->outlet, [$this->teh->id => 1]);

        $this->actingAs($this->asm)->get(route('asm.orders.show', $order))->assertNotFound();
        $this->actingAs($this->asm)->post(route('asm.orders.cancel', $order), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.orders.index'))->assertOk()->assertDontSee($order->number);
        $this->assertSame(OrderStatus::MenungguVerifikasi, $order->refresh()->status);
    }

    public function test_cancel_only_pending_own_order(): void
    {
        $this->store([$this->teh->id => 1]);
        $verified = Order::sole();
        $this->actingAs($this->asm)->post(route('asm.orders.cancel', $verified), ['reason' => 'Batal'])->assertSessionHasErrors('order');

        $pending = Order::create([
            'number' => 'SO-20261120-0099', 'outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id,
            'created_by' => $this->asm->id, 'source' => 'manual', 'order_date' => '2026-11-20', 'total' => 0,
        ]);
        $this->actingAs($this->asm)->get(route('asm.orders.show', $pending))->assertOk()->assertSee('Batalkan order');
        $this->actingAs($this->asm)->post(route('asm.orders.cancel', $pending), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->asm)->post(route('asm.orders.cancel', $pending), ['reason' => 'Outlet batal'])
            ->assertRedirect(route('asm.orders.show', $pending));

        $this->assertSame([OrderStatus::Dibatalkan, 'Outlet batal'], [$pending->refresh()->status, $pending->cancel_reason]);
    }

    public function test_order_numbers_are_sequential_per_day(): void
    {
        $this->store([$this->teh->id => 1]);
        $this->store([$this->teh->id => 1]);

        Carbon::setTestNow(Carbon::parse('2026-11-21 08:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-21 08:00:00', 'Asia/Jakarta'));
        $this->store([$this->teh->id => 1]);

        $this->assertSame(
            ['SO-20261120-0001', 'SO-20261120-0002', 'SO-20261121-0001'],
            Order::orderBy('id')->pluck('number')->all(),
        );
    }

    public function test_other_roles_forbidden(): void
    {
        foreach ([User::factory()->master()->create(), User::factory()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.orders.index'))->assertForbidden();
            $this->actingAs($user)->get(route('asm.orders.create'))->assertForbidden();
            $this->store([$this->teh->id => 1], as: $user)->assertForbidden();
        }
        $this->assertSame(0, Order::count());
    }

    public function test_menu_shows_order(): void
    {
        $this->actingAs($this->asm)->get(route('asm.dashboard'))->assertOk()->assertSee(route('asm.orders.index'), false);
    }
}
