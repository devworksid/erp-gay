<?php

namespace Tests\Feature\Master;

use App\Enums\RequestStatus;
use App\Enums\StockMovementType;
use App\Models\ApprovalLog;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\OutletChangeRequestService;
use App\Services\StockRequestService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Approval langkah 2: input stok, edit stok, perubahan data outlet.
 */
class ApprovalStockOutletTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private User $logistik;

    private User $asm;

    private Area $kota;

    private Area $sooko;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->master = User::factory()->master()->create(['name' => 'Master Utama']);
        $this->logistik = User::factory()->logistik()->create(['name' => 'Budi Gudang']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara']);
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->product = Product::factory()->create(['name' => 'Air Mineral 600 ml', 'unit' => 'dus']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function stock(int $qty, ?Area $area = null): void
    {
        app(StockService::class)->apply($this->product, $area ?? $this->kota, $qty, StockMovementType::StokMasuk);
    }

    private function current(?Area $area = null): int
    {
        return StockRequestService::currentStock($this->product->id, ($area ?? $this->kota)->id);
    }

    private function input(int $qty, ?Area $area = null): StockRequest
    {
        return app(StockRequestService::class)->submitInput($this->product, $area ?? $this->kota, $qty, 'Barang datang dari supplier.', $this->logistik);
    }

    private function edit(int $newQty, ?Area $area = null): StockRequest
    {
        return app(StockRequestService::class)->submitEdit($this->product, $area ?? $this->kota, $newQty, 'Hasil stock opname.', $this->logistik);
    }

    private function outlet(array $attrs = []): Outlet
    {
        return Outlet::factory()->create($attrs + [
            'name' => 'Toko Makmur', 'owner_name' => 'Pak Budi', 'area_id' => $this->kota->id,
            'latitude' => -7.4722, 'longitude' => 112.4338,
        ]);
    }

    private function show(string $type, int $id)
    {
        return $this->actingAs($this->master)->get(route('master.approvals.show', [$type, $id]))->assertOk();
    }

    private function approve(string $type, int $id)
    {
        return $this->actingAs($this->master)->post(route('master.approvals.approve', [$type, $id]));
    }

    private function reject(string $type, int $id, ?string $note = 'Mohon lampirkan surat jalan.')
    {
        return $this->actingAs($this->master)->from(route('master.approvals.show', [$type, $id]))
            ->post(route('master.approvals.reject', [$type, $id]), $note === null ? [] : ['note' => $note]);
    }

    // ---------------------------------------------------------------------
    // Daftar
    // ---------------------------------------------------------------------

    public function test_index_lists_new_types_with_filters(): void
    {
        $in = $this->input(24);
        $this->stock(10, $this->sooko);
        $ed = $this->edit(7, $this->sooko);
        $oc = app(OutletChangeRequestService::class)->submit($this->outlet(), ['owner_name' => 'Bu Sari'], 'Ganti pemilik.', $this->asm);

        $response = $this->actingAs($this->master)->get(route('master.approvals.index'))->assertOk()
            ->assertSee('Input stok (1)')
            ->assertSee('Edit stok (1)')
            ->assertSee('Perubahan data outlet (1)')
            ->assertSee('Air Mineral 600 ml · Kota Mojokerto · +24 dus')
            ->assertSee('Air Mineral 600 ml · Sooko · 10 → 7')
            ->assertSee('Toko Makmur · 1 data diubah');
        $this->assertCount(3, $response->viewData('items')->items());

        $keys = fn (array $q) => collect($this->actingAs($this->master)->get(route('master.approvals.index', $q))->viewData('items')->items())
            ->map(fn ($i) => $i->type.':'.$i->id)->all();

        $this->assertSame(["stock_input:{$in->id}"], $keys(['jenis' => 'stock_input']));
        $this->assertSame(["stock_edit:{$ed->id}"], $keys(['jenis' => 'stock_edit']));
        $this->assertEqualsCanonicalizing(["stock_input:{$in->id}", "outlet_change:{$oc->id}"], $keys(['area' => $this->kota->id]));
        $this->assertSame(["stock_edit:{$ed->id}"], $keys(['area' => $this->sooko->id]));
        $this->assertSame(["outlet_change:{$oc->id}"], $keys(['q' => 'makmur']));
        $this->assertSame(3, app(ApprovalInboxService::class)->menuCount());
    }

    // ---------------------------------------------------------------------
    // Input stok
    // ---------------------------------------------------------------------

    public function test_show_and_approve_stock_input(): void
    {
        $this->stock(30);
        $request = $this->input(24);
        $this->stock(5); // stok berubah setelah diajukan: 35

        $this->show('stock_input', $request->id)
            ->assertSee('Detail input stok')
            ->assertSee($this->product->sku)
            ->assertSee(route('master.products.show', $this->product))
            ->assertSee('+24 dus')
            ->assertSee('Stok setelah disetujui')
            ->assertSeeInOrder(['Stok saat diajukan', '30', 'Stok saat ini', '35', 'Stok setelah disetujui', '59'])
            ->assertSee('akan menjadi 59');

        Cache::put(ApprovalInboxService::MENU_CACHE_KEY, 99);
        $this->approve('stock_input', $request->id)->assertRedirect(route('master.approvals.index'))->assertSessionHas('success', 'Pengajuan disetujui.');

        $request->refresh();
        $this->assertSame(RequestStatus::Approved, $request->status);
        $this->assertSame($this->master->id, $request->decided_by);
        $this->assertSame(59, $this->current());

        $movement = StockMovement::find($request->stock_movement_id);
        $this->assertSame(StockMovementType::StokMasuk, $movement->type);
        $this->assertSame(24, $movement->quantity);
        $this->assertSame(59, $movement->balance_after);
        $this->assertSame($request->getMorphClass(), $movement->reference_type);
        $this->assertSame($request->id, $movement->reference_id);
        $this->assertSame($this->master->id, $movement->created_by);

        $this->assertDatabaseHas('approval_logs', ['type' => 'stock_input', 'subject_type' => StockRequest::class, 'subject_id' => $request->id, 'action' => 'approved']);
        $this->assertNull(Cache::get(ApprovalInboxService::MENU_CACHE_KEY));
    }

    // ---------------------------------------------------------------------
    // Edit stok
    // ---------------------------------------------------------------------

    public function test_edit_uses_current_stock_and_warns_when_changed(): void
    {
        $this->stock(50);
        $request = $this->edit(40);   // diajukan saat 50
        $this->stock(8);              // sekarang 58

        $this->show('stock_edit', $request->id)
            ->assertSee('Stok berubah sejak diajukan (dari 50 menjadi 58). Jika disetujui, stok akan menjadi 40.')
            ->assertSee('−18')
            ->assertSee('akan menjadi 40 (selisih −18)');

        $this->approve('stock_edit', $request->id);

        $this->assertSame(40, $this->current());
        $request->refresh();
        $movement = $request->movement;
        $this->assertSame(StockMovementType::Penyesuaian, $movement->type);
        $this->assertSame(-18, $movement->quantity);
        $this->assertSame(40, $movement->balance_after);
        $this->assertSame($request->id, $movement->reference_id);
    }

    public function test_edit_without_drift_has_no_warning_and_positive_diff(): void
    {
        $this->stock(10);
        $request = $this->edit(25);

        $this->show('stock_edit', $request->id)->assertDontSee('Stok berubah sejak diajukan')->assertSee('+15');
        $this->approve('stock_edit', $request->id);
        $this->assertSame(25, $this->current());
        $this->assertSame(15, $request->fresh()->movement->quantity);
    }

    public function test_edit_with_zero_difference_is_approved_without_movement(): void
    {
        $this->stock(10);
        $request = $this->edit(12);
        $this->stock(2); // sudah 12 sebelum disetujui
        $movements = StockMovement::count();

        $this->show('stock_edit', $request->id)->assertSee('pengajuan disetujui tanpa perubahan stok');
        $this->approve('stock_edit', $request->id);

        $request->refresh();
        $this->assertSame(RequestStatus::Approved, $request->status);
        $this->assertNull($request->stock_movement_id);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(12, $this->current());
    }

    // ---------------------------------------------------------------------
    // Tolak & aturan umum
    // ---------------------------------------------------------------------

    public function test_reject_stock_and_outlet_requests(): void
    {
        $this->stock(10);
        $in = $this->input(5);
        $ed = $this->edit(3);
        $oc = app(OutletChangeRequestService::class)->submit($outlet = $this->outlet(), ['owner_name' => 'Bu Sari'], null, $this->asm);
        $movements = StockMovement::count();

        $this->reject('stock_input', $in->id, null)->assertSessionHasErrors('note');
        $this->assertTrue($in->fresh()->isPending());

        foreach ([['stock_input', $in], ['stock_edit', $ed], ['outlet_change', $oc]] as [$type, $model]) {
            $this->reject($type, $model->id, 'Data belum sesuai, mohon revisi.');
            $model->refresh();
            $this->assertSame(RequestStatus::Rejected, $model->status);
            $this->assertSame('Data belum sesuai, mohon revisi.', $model->rejection_note);
            $this->assertSame($this->master->id, $model->decided_by);
            $this->assertNotNull($model->decided_at);
        }

        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(10, $this->current());
        $this->assertSame('Pak Budi', $outlet->fresh()->owner_name);
        $this->assertNull($oc->fresh()->applied_at);
        $this->assertSame(3, ApprovalLog::where('action', 'rejected')->count());
    }

    public function test_already_decided_is_refused(): void
    {
        $request = $this->input(5);
        $this->approve('stock_input', $request->id);

        $this->approve('stock_input', $request->id)->assertSessionHas('error', 'Pengajuan ini sudah diputuskan sebelumnya.');
        $this->reject('stock_input', $request->id)->assertSessionHas('error', 'Pengajuan ini sudah diputuskan sebelumnya.');

        $this->assertSame(5, $this->current());
        $this->assertSame(1, ApprovalLog::count());
    }

    public function test_deleted_product_cannot_be_approved(): void
    {
        $request = $this->input(5);
        $this->product->delete();

        $this->approve('stock_input', $request->id)
            ->assertRedirect(route('master.approvals.show', ['stock_input', $request->id]))
            ->assertSessionHas('error', 'Produk sudah dihapus, pengajuan stok tidak bisa disetujui. Tolak pengajuan ini.');

        $this->assertTrue($request->fresh()->isPending());
        $this->assertSame(0, ApprovalLog::count());
        $this->assertSame(0, $this->current());
    }

    public function test_type_mismatch_is_404(): void
    {
        $request = $this->input(5);

        // Pengajuan input tidak bisa dibuka/diputuskan sebagai edit.
        $this->actingAs($this->master)->get(route('master.approvals.show', ['stock_edit', $request->id]))->assertNotFound();
        $this->approve('stock_edit', $request->id)->assertNotFound();
        $this->assertTrue($request->fresh()->isPending());
    }

    // ---------------------------------------------------------------------
    // Perubahan outlet
    // ---------------------------------------------------------------------

    public function test_show_outlet_change_with_drift_and_location(): void
    {
        $outlet = $this->outlet(['type' => 'toko']);
        $request = app(OutletChangeRequestService::class)->submit($outlet, [
            'owner_name' => 'Bu Sari', 'type' => 'warung', 'latitude' => -7.4800, 'longitude' => 112.4400,
        ], 'Pindah lokasi.', $this->asm);
        $outlet->update(['owner_name' => 'Pak Joko']); // berubah setelah diajukan

        $this->show('outlet_change', $request->id)
            ->assertSee($outlet->code)
            ->assertSee(route('master.outlets.show', $outlet))
            ->assertSee('Data yang diubah')
            ->assertSee('Pak Joko')
            ->assertSee('Bu Sari')
            ->assertSee('Warung')
            ->assertSee('Data ini sudah berubah sejak diajukan.')
            ->assertSee('Lokasi lama')
            ->assertSee('Lokasi baru')
            ->assertSee('https://www.google.com/maps?q=-7.4722,112.4338', false)
            ->assertSee('https://www.google.com/maps?q=-7.48,112.44', false)
            ->assertSee('<iframe', false)
            ->assertSee('Pindah lokasi.')
            ->assertSee('Asmara');

        // Hanya baris pemilik yang berubah: catatan muncul sekali di tabel desktop + sekali di daftar mobile.
        $this->assertSame(2, substr_count($this->show('outlet_change', $request->id)->getContent(), 'Data ini sudah berubah sejak diajukan.'));
    }

    public function test_approve_outlet_change_applies_allowed_fields_and_location_audit(): void
    {
        $outlet = $this->outlet(['notes' => 'Catatan asli']);
        $request = app(OutletChangeRequestService::class)->submit($outlet, [
            'owner_name' => 'Bu Sari', 'phone' => '082233445566', 'latitude' => -7.4800, 'longitude' => 112.4400,
        ], null, $this->asm);
        // Field di luar daftar yang diizinkan (mis. disisipkan langsung ke DB) tidak diterapkan.
        $request->forceFill(['changes' => $request->changes + ['notes' => ['old' => 'Catatan asli', 'new' => 'Disusupkan']]])->save();

        $this->approve('outlet_change', $request->id);

        $outlet->refresh();
        $this->assertSame('Bu Sari', $outlet->owner_name);
        $this->assertSame('082233445566', $outlet->phone);
        $this->assertEquals(-7.48, (float) $outlet->latitude);
        $this->assertEquals(112.44, (float) $outlet->longitude);
        $this->assertSame($this->master->id, $outlet->location_updated_by);
        $this->assertNotNull($outlet->location_updated_at);
        $this->assertSame('Catatan asli', $outlet->notes);

        $request->refresh();
        $this->assertSame(RequestStatus::Approved, $request->status);
        $this->assertNotNull($request->applied_at);
        $this->assertDatabaseHas('approval_logs', ['type' => 'outlet_change', 'subject_id' => $request->id, 'action' => 'approved']);
    }

    public function test_outlet_change_without_location_keeps_location_audit(): void
    {
        $outlet = $this->outlet();
        $request = app(OutletChangeRequestService::class)->submit($outlet, ['owner_name' => 'Bu Sari'], null, $this->asm);

        $this->approve('outlet_change', $request->id);

        $this->assertNull($outlet->fresh()->location_updated_by);
        $this->show('outlet_change', $request->id)->assertDontSee('Lokasi baru');
    }

    public function test_deleted_outlet_cannot_be_approved(): void
    {
        $outlet = $this->outlet();
        $request = app(OutletChangeRequestService::class)->submit($outlet, ['owner_name' => 'Bu Sari'], null, $this->asm);
        $outlet->delete();

        $this->approve('outlet_change', $request->id)->assertSessionHas('error');
        $this->assertTrue($request->fresh()->isPending());
    }

    // ---------------------------------------------------------------------
    // Integrasi
    // ---------------------------------------------------------------------

    public function test_logistics_report_lists_stock_requests(): void
    {
        $this->stock(10);
        $in = $this->input(24);
        $ed = $this->edit(4);
        $sookoIn = $this->input(3, $this->sooko);

        $response = $this->actingAs($this->master)->get(route('master.logistics-report.index'))->assertOk()
            ->assertSee('Pengajuan stok')
            ->assertSee('+24')
            ->assertSee('10 → 4')
            ->assertSee(route('master.approvals.show', ['stock_input', $in->id]))
            ->assertSee(route('master.approvals.show', ['stock_edit', $ed->id]));
        $this->assertCount(3, $response->viewData('stockRequests'));

        $this->assertSame([$sookoIn->id], $this->actingAs($this->master)->get(route('master.logistics-report.index', ['area' => $this->sooko->id]))
            ->viewData('stockRequests')->pluck('id')->all());
        $this->assertCount(0, $this->actingAs($this->master)->get(route('master.logistics-report.index', ['periode' => 'bulan_lalu']))->viewData('stockRequests'));
    }

    public function test_product_detail_shows_pending_stock_requests(): void
    {
        $this->actingAs($this->master)->get(route('master.products.show', $this->product))->assertDontSee('pengajuan stok menunggu approval');

        $this->input(5);
        $this->actingAs($this->master)->get(route('master.products.show', $this->product))
            ->assertSee('Ada 1 pengajuan stok menunggu approval.')
            ->assertSee(route('master.approvals.index', ['jenis' => 'stock_input', 'q' => $this->product->sku]));

        $this->stock(2);
        $this->edit(9);
        $this->actingAs($this->master)->get(route('master.products.show', $this->product))
            ->assertSee('Ada 2 pengajuan stok menunggu approval.')
            ->assertSee(route('master.approvals.index', ['q' => $this->product->sku]));
    }

    public function test_outlet_detail_shows_pending_change_alert(): void
    {
        $outlet = $this->outlet();
        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))->assertDontSee('Ada pengajuan perubahan data outlet');

        $request = app(OutletChangeRequestService::class)->submit($outlet, ['owner_name' => 'Bu Sari'], null, $this->asm);
        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))
            ->assertSee('Ada pengajuan perubahan data outlet yang menunggu approval.')
            ->assertSee(route('master.approvals.show', ['outlet_change', $request->id]));

        $this->approve('outlet_change', $request->id);
        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))->assertDontSee('Ada pengajuan perubahan data outlet');
    }
}
