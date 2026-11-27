<?php

namespace Tests\Feature\Asm;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductApprovalStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentStock;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use App\Services\ConsignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Feature tests untuk kotak masuk Approval ASM (asm.approval.index).
 *
 * Cakupan:
 * - ASM hanya melihat item di areanya.
 * - Item yang sudah disetujui/ditolak tidak muncul.
 * - Filter jenis bekerja dan link detail mengarah ke route yang benar.
 * - Redirect kembali ke kotak masuk saat ?from=approval.
 * - Role selain ASM → 403.
 */
class ApprovalInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private User $sales;
    private Area $area;
    private Area $otherArea;
    private Outlet $outlet;
    private Outlet $otherOutlet;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(ConsignmentService::disk());

        $this->area = Area::factory()->create(['name' => 'Area ASM']);
        $this->otherArea = Area::factory()->create(['name' => 'Area Lain']);

        $this->asm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);

        $this->sales = User::factory()->create(['role' => 'sales', 'asm_id' => $this->asm->id]);

        $this->outlet = Outlet::factory()->create(['area_id' => $this->area->id]);
        $this->otherOutlet = Outlet::factory()->create(['area_id' => $this->otherArea->id]);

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

        ConsignmentStock::create([
            'outlet_id' => $this->outlet->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 10000,
        ]);
    }

    // -------------------------------------------------------------------------
    // 1. Halaman dapat diakses ASM
    // -------------------------------------------------------------------------

    public function test_asm_can_access_approval_inbox(): void
    {
        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk();
        $response->assertSeeText('Approval');
    }

    // -------------------------------------------------------------------------
    // 2. Role selain ASM → 403
    // -------------------------------------------------------------------------

    public function test_non_asm_cannot_access_approval_inbox(): void
    {
        $master = User::factory()->master()->create();
        $this->actingAs($master)->get(route('asm.approval.index'))->assertForbidden();

        $this->actingAs($this->sales)->get(route('asm.approval.index'))->assertForbidden();
    }

    // -------------------------------------------------------------------------
    // 3. ASM hanya melihat item di areanya
    // -------------------------------------------------------------------------

    public function test_asm_only_sees_items_in_their_area(): void
    {
        $otherAsm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $otherAsm->id,
            'area_id' => $this->otherArea->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);
        $otherSales = User::factory()->create(['role' => 'sales', 'asm_id' => $otherAsm->id]);

        // Order di area ASM ini
        $orderInArea = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);

        // Order di area lain
        $orderOutArea = $this->makeOrder($otherSales, $this->otherOutlet, OrderStatus::MenungguVerifikasi);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk();
        $response->assertSeeText($orderInArea->number);
        $response->assertDontSeeText($orderOutArea->number);
    }

    // -------------------------------------------------------------------------
    // 4. Item sudah disetujui/ditolak tidak muncul
    // -------------------------------------------------------------------------

    public function test_approved_or_rejected_items_do_not_appear(): void
    {
        $pendingOrder = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $approvedOrder = $this->makeOrder($this->sales, $this->outlet, OrderStatus::Terverifikasi);
        $rejectedOrder = $this->makeOrder($this->sales, $this->outlet, OrderStatus::Ditolak);

        $pendingLapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi);
        $approvedLapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::Tervalidasi);
        $rejectedLapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::Ditolak);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk();
        // Yang pending muncul
        $response->assertSeeText($pendingOrder->number);
        $response->assertSeeText($pendingLapor->number);
        // Yang sudah diputuskan tidak muncul
        $response->assertDontSeeText($approvedOrder->number);
        $response->assertDontSeeText($rejectedOrder->number);
        $response->assertDontSeeText($approvedLapor->number);
        $response->assertDontSeeText($rejectedLapor->number);
    }

    // -------------------------------------------------------------------------
    // 5. Filter jenis bekerja
    // -------------------------------------------------------------------------

    public function test_filter_type_order_shows_only_orders(): void
    {
        $order = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $lapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'order']));

        $response->assertOk();
        $response->assertSeeText($order->number);
        $response->assertDontSeeText($lapor->number);
    }

    public function test_filter_type_lapor_shows_only_lapor(): void
    {
        $order = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $lapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'lapor']));

        $response->assertOk();
        $response->assertSeeText($lapor->number);
        $response->assertDontSeeText($order->number);
    }

    // -------------------------------------------------------------------------
    // 6. Link detail mengarah ke route yang benar
    // -------------------------------------------------------------------------

    public function test_order_detail_link_points_to_order_recap_show(): void
    {
        $order = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk();
        $expectedUrl = route('asm.order-recap.show', $order->id).'?from=approval';
        $response->assertSee($expectedUrl, false);
    }

    public function test_lapor_detail_link_points_to_report_konsinyasi_show(): void
    {
        $lapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi);

        $response = $this->actingAs($this->asm)->get(route('asm.approval.index'));

        $response->assertOk();
        $expectedUrl = route('asm.report-konsinyasi.show', $lapor->id).'?from=approval';
        $response->assertSee($expectedUrl, false);
    }

    // -------------------------------------------------------------------------
    // 7. Redirect kembali ke kotak masuk saat ?from=approval
    // -------------------------------------------------------------------------

    public function test_verify_order_with_from_approval_redirects_to_inbox(): void
    {
        $order = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $this->makeOrderItem($order);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.order-recap.verify', $order).'?from=approval');

        $response->assertRedirect(route('asm.approval.index'));
    }

    public function test_reject_order_with_from_approval_redirects_to_inbox(): void
    {
        $order = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $this->makeOrderItem($order);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.order-recap.reject', $order).'?from=approval', [
                'note' => 'Stok tidak cukup untuk pesanan ini.',
            ]);

        $response->assertRedirect(route('asm.approval.index'));
    }

    public function test_verify_order_without_from_approval_redirects_to_show(): void
    {
        $order = $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $this->makeOrderItem($order);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.order-recap.verify', $order));

        $response->assertRedirect(route('asm.order-recap.show', $order));
    }

    public function test_approve_lapor_with_from_approval_redirects_to_inbox(): void
    {
        // Laporan tanpa pembayaran: bisa langsung disetujui
        $lapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi, noPay: true);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.approve', $lapor).'?from=approval');

        $response->assertRedirect(route('asm.approval.index'));
    }

    public function test_reject_lapor_with_from_approval_redirects_to_inbox(): void
    {
        $lapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.reject', $lapor).'?from=approval', [
                'note' => 'Data tidak sesuai.',
            ]);

        $response->assertRedirect(route('asm.approval.index'));
    }

    public function test_approve_lapor_without_from_approval_redirects_to_show(): void
    {
        $lapor = $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi, noPay: true);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.approve', $lapor));

        $response->assertRedirect(route('asm.report-konsinyasi.show', $lapor));
    }

    // -------------------------------------------------------------------------
    // 8. Service menuCount hanya menghitung item di area ASM
    // -------------------------------------------------------------------------

    public function test_menu_count_only_counts_items_in_asm_area(): void
    {
        $otherAsm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $otherAsm->id,
            'area_id' => $this->otherArea->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);
        $otherSales = User::factory()->create(['role' => 'sales', 'asm_id' => $otherAsm->id]);

        // 1 order di area ASM + 1 lapor di area ASM
        $this->makeOrder($this->sales, $this->outlet, OrderStatus::MenungguVerifikasi);
        $this->makeLaporDoc($this->sales, $this->outlet, ConsignmentStatus::MenungguValidasi);

        // 1 order di area lain (tidak dihitung untuk ASM ini)
        $this->makeOrder($otherSales, $this->otherOutlet, OrderStatus::MenungguVerifikasi);

        $service = app(AsmApprovalInboxService::class);

        $this->assertSame(2, $service->totalPending($this->asm));
        $this->assertSame(1, $service->totalPending($otherAsm));
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    private function makeOrder(User $by, Outlet $outlet, OrderStatus $status): Order
    {
        $date = now()->toDateString();
        $dateKey = str_replace('-', '', $date);

        return Order::create([
            'number' => 'SO-'.$dateKey.'-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'created_by' => $by->id,
            'source' => \App\Enums\OrderSource::Manual,
            'order_date' => $date,
            'status' => $status,
            'subtotal' => 10000,
            'total' => 10000,
        ]);
    }

    private function makeOrderItem(Order $order): void
    {
        \App\Models\OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit' => $this->product->unit_label ?? 'Pcs',
            'unit_price' => 10000,
            'line_total' => 10000,
        ]);
    }

    private function makeLaporDoc(User $by, Outlet $outlet, ConsignmentStatus $status, bool $noPay = false): ConsignmentDocument
    {
        $date = now()->toDateString();
        $dateKey = str_replace('-', '', $date);

        $doc = ConsignmentDocument::create([
            'number' => 'KSL-'.$dateKey.'-'.str_pad((string) random_int(1, 999), 4, '0', STR_PAD_LEFT),
            'type' => ConsignmentDocumentType::Lapor,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'created_by' => $by->id,
            'document_date' => $date,
            'status' => $status,
            'total' => 10000,
            'payment_amount' => $noPay ? 0 : 10000,
        ]);

        ConsignmentDocumentItem::create([
            'document_id' => $doc->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
        ]);

        return $doc;
    }
}
