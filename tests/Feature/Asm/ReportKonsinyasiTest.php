<?php

namespace Tests\Feature\Asm;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\ProductApprovalStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\ConsignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportKonsinyasiTest extends TestCase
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

        // Setup stok konsinyasi di outlet
        ConsignmentStock::create([
            'outlet_id' => $this->outlet->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 10000,
        ]);
    }

    // -----------------------------------------------------------------------
    // 1. ASM hanya melihat laporan di areanya; area lain → 404
    // -----------------------------------------------------------------------

    public function test_asm_melihat_laporan_di_areanya(): void
    {
        $doc = $this->makeLaporDoc($this->asm, $this->outlet, 2);

        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.index'))
            ->assertOk()
            ->assertSee($doc->number);
    }

    public function test_asm_tidak_melihat_laporan_area_lain(): void
    {
        ConsignmentStock::create([
            'outlet_id' => $this->otherOutlet->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 10000,
        ]);

        $otherAsm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $otherAsm->id,
            'area_id' => $this->otherArea->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);

        $otherDoc = $this->makeLaporDoc($otherAsm, $this->otherOutlet, 1);

        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.index'))
            ->assertOk()
            ->assertDontSee($otherDoc->number);
    }

    public function test_show_laporan_area_lain_mengembalikan_404(): void
    {
        ConsignmentStock::create([
            'outlet_id' => $this->otherOutlet->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 10000,
        ]);

        $otherAsm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $otherAsm->id,
            'area_id' => $this->otherArea->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);

        $otherDoc = $this->makeLaporDoc($otherAsm, $this->otherOutlet, 1);

        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.show', $otherDoc))
            ->assertNotFound();
    }

    // -----------------------------------------------------------------------
    // 2. Laporan buatan ASM langsung disetujui dan pembayaran tercatat
    // -----------------------------------------------------------------------

    public function test_laporan_asm_langsung_disetujui_dan_pembayaran_tercatat(): void
    {
        Storage::fake(ConsignmentService::disk());

        $proof = UploadedFile::fake()->image('bukti.jpg');

        $response = $this->actingAs($this->asm)->post(
            route('asm.consignments.report.store', $this->outlet),
            [
                'items' => [$this->product->id => 3],
                'payment_amount' => 30000,
                'paid_at' => now()->toDateString(),
                'payment_proof' => $proof,
                'payment_notes' => 'Test laporan ASM',
            ]
        );

        $response->assertRedirect();

        $doc = ConsignmentDocument::query()
            ->where('type', ConsignmentDocumentType::Lapor->value)
            ->where('outlet_id', $this->outlet->id)
            ->latest()
            ->firstOrFail();

        // Langsung tervalidasi
        $this->assertEquals(ConsignmentStatus::Tervalidasi, $doc->status);

        // Stok berkurang
        $stock = ConsignmentStock::where('outlet_id', $this->outlet->id)
            ->where('product_id', $this->product->id)
            ->first();
        $this->assertEquals(7, $stock->quantity);

        // Pembayaran tercatat
        $payment = ConsignmentPayment::where('outlet_id', $this->outlet->id)
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->latest()
            ->first();
        $this->assertNotNull($payment);
        $this->assertEquals(30000, $payment->amount);
    }

    // -----------------------------------------------------------------------
    // 3. Menyetujui laporan Sales menambah qty terjual dan mengurangi piutang tepat satu kali
    // -----------------------------------------------------------------------

    public function test_setujui_laporan_sales_menambah_qty_dan_piutang_berkurang(): void
    {
        $doc = $this->makeLaporDoc($this->sales, $this->outlet, 2, ['payment_amount' => 15000]);

        $this->assertEquals(ConsignmentStatus::MenungguValidasi, $doc->status);

        $stockBefore = ConsignmentStock::where('outlet_id', $this->outlet->id)
            ->where('product_id', $this->product->id)->value('quantity');

        $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.approve', $doc))
            ->assertRedirect(route('asm.report-konsinyasi.show', $doc));

        $doc->refresh();
        $this->assertEquals(ConsignmentStatus::Tervalidasi, $doc->status);

        // Stok berkurang tepat 2
        $stockAfter = ConsignmentStock::where('outlet_id', $this->outlet->id)
            ->where('product_id', $this->product->id)->value('quantity');
        $this->assertEquals($stockBefore - 2, $stockAfter);

        // Pembayaran tercatat
        $payment = ConsignmentPayment::where('outlet_id', $this->outlet->id)
            ->where('status', ConsignmentStatus::Tervalidasi->value)->first();
        $this->assertNotNull($payment);
        $this->assertEquals(15000, $payment->amount);
    }

    public function test_persetujuan_kedua_ditolak(): void
    {
        $doc = $this->makeLaporDoc($this->sales, $this->outlet, 2, ['payment_amount' => 15000]);

        $this->actingAs($this->asm)->post(route('asm.report-konsinyasi.approve', $doc));
        $doc->refresh();
        $this->assertEquals(ConsignmentStatus::Tervalidasi, $doc->status);

        // Coba setujui lagi
        $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.approve', $doc))
            ->assertRedirect();

        // Status tetap Tervalidasi (tidak error, hanya redirect dengan error)
        $doc->refresh();
        $this->assertEquals(ConsignmentStatus::Tervalidasi, $doc->status);

        // Pembayaran tidak berlipat
        $count = ConsignmentPayment::where('outlet_id', $this->outlet->id)->count();
        $this->assertEquals(1, $count);
    }

    // -----------------------------------------------------------------------
    // 4. Qty melebihi sisa → ditolak; nominal melebihi sisa tagihan → ditolak; tanpa bukti → ditolak
    // -----------------------------------------------------------------------

    public function test_nominal_melebihi_total_terjual_ditolak(): void
    {
        // Buat laporan yang belum divalidasi dengan nominal > total
        // Total = 2 × 10000 = 20000, tapi payment_amount = 50000
        $this->actingAs($this->asm)->post(
            route('asm.consignments.report.store', $this->outlet),
            [
                'items' => [$this->product->id => 2],
                'payment_amount' => 50000,
                'paid_at' => now()->toDateString(),
                'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
            ]
        )->assertSessionHasErrors(['payment_amount']);
    }

    public function test_tanpa_bukti_pembayaran_ditolak(): void
    {
        $this->actingAs($this->asm)->post(
            route('asm.consignments.report.store', $this->outlet),
            [
                'items' => [$this->product->id => 2],
                'payment_amount' => 20000,
                'paid_at' => now()->toDateString(),
                // tidak ada payment_proof
            ]
        )->assertSessionHasErrors(['payment_proof']);
    }

    public function test_tanggal_di_masa_depan_ditolak(): void
    {
        $this->actingAs($this->asm)->post(
            route('asm.consignments.report.store', $this->outlet),
            [
                'items' => [$this->product->id => 2],
                'payment_amount' => 20000,
                'paid_at' => now()->addDays(5)->toDateString(),
                'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
            ]
        )->assertSessionHasErrors(['paid_at']);
    }

    // -----------------------------------------------------------------------
    // 5. Tolak tanpa alasan → error; tolak tidak mengubah data
    // -----------------------------------------------------------------------

    public function test_tolak_tanpa_alasan_error(): void
    {
        $doc = $this->makeLaporDoc($this->sales, $this->outlet, 2);

        $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.reject', $doc), ['note' => ''])
            ->assertSessionHasErrors(['note']);

        $doc->refresh();
        $this->assertEquals(ConsignmentStatus::MenungguValidasi, $doc->status);
    }

    public function test_tolak_tidak_mengubah_stok_dan_pembayaran(): void
    {
        $doc = $this->makeLaporDoc($this->sales, $this->outlet, 3);

        $stockBefore = ConsignmentStock::where('outlet_id', $this->outlet->id)
            ->where('product_id', $this->product->id)->value('quantity');
        $paymentBefore = ConsignmentPayment::where('outlet_id', $this->outlet->id)->count();

        $this->actingAs($this->asm)
            ->post(route('asm.report-konsinyasi.reject', $doc), ['note' => 'Data tidak sesuai'])
            ->assertRedirect(route('asm.report-konsinyasi.show', $doc));

        $doc->refresh();
        $this->assertEquals(ConsignmentStatus::Ditolak, $doc->status);

        // Stok tidak berubah
        $stockAfter = ConsignmentStock::where('outlet_id', $this->outlet->id)
            ->where('product_id', $this->product->id)->value('quantity');
        $this->assertEquals($stockBefore, $stockAfter);

        // Pembayaran tidak ada
        $this->assertEquals($paymentBefore, ConsignmentPayment::where('outlet_id', $this->outlet->id)->count());
    }

    // -----------------------------------------------------------------------
    // 6. Role selain ASM → 403
    // -----------------------------------------------------------------------

    public function test_role_selain_asm_ditolak(): void
    {
        $doc = $this->makeLaporDoc($this->asm, $this->outlet, 1);

        $nonAsm = User::factory()->create(['role' => 'sales']);

        $this->actingAs($nonAsm)->get(route('asm.report-konsinyasi.index'))->assertForbidden();
        $this->actingAs($nonAsm)->get(route('asm.report-konsinyasi.show', $doc))->assertForbidden();
        $this->actingAs($nonAsm)->post(route('asm.report-konsinyasi.approve', $doc))->assertForbidden();
        $this->actingAs($nonAsm)->post(route('asm.report-konsinyasi.reject', $doc), ['note' => 'x'])->assertForbidden();
    }

    // -----------------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------------

    /**
     * Buat ConsignmentDocument type=lapor dengan item dan data pembayaran langsung di DB.
     * Tanpa memanggil service (untuk menghindari efek stok di setup), kecuali diperlukan.
     *
     * @param  array<string, mixed>  $extra  field tambahan pada document
     */
    private function makeLaporDoc(User $by, Outlet $outlet, int $qty, array $extra = []): ConsignmentDocument
    {
        $date = now()->toDateString();
        $dateKey = str_replace('-', '', $date);

        $doc = ConsignmentDocument::create(array_merge([
            'number' => 'KSL-'.$dateKey.'-'.str_pad((string) random_int(1, 999), 4, '0', STR_PAD_LEFT),
            'type' => ConsignmentDocumentType::Lapor,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'created_by' => $by->id,
            'document_date' => $date,
            'status' => ConsignmentStatus::MenungguValidasi,
            'total' => $qty * 10000,
            'payment_amount' => $qty * 10000,
            'paid_at' => $date,
            'payment_proof_path' => 'consignment-payments/2026/11/proof-test.jpg',
        ], $extra));

        ConsignmentDocumentItem::create([
            'document_id' => $doc->id,
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => 10000,
            'line_total' => $qty * 10000,
        ]);

        return $doc;
    }
}
