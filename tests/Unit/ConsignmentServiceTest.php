<?php

namespace Tests\Unit;

use App\Enums\ConsignmentCondition;
use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ConsignmentService;
use App\Services\OrderService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ConsignmentService: titip ASM langsung tervalidasi, stok area & stok konsinyasi,
 * stok tersedia (pending order/titip/lapor), batal/tolak, atomic saat stok kurang;
 * langkah 2: lapor terjual (tagihan), retur baik/rusak, pembayaran & cicilan.
 * "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class ConsignmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private ConsignmentService $service;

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

        $this->service = app(ConsignmentService::class);
        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id, 'area_id' => $this->area->id,
            'start_date' => '2026-11-01', 'end_date' => null,
        ]);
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

    /** @param array<int, int> $items */
    private function pendingTitip(User $by, array $items, ?string $number = null): ConsignmentDocument
    {
        $date = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString();
        $document = ConsignmentDocument::create([
            'number' => $number ?? ConsignmentDocument::nextNumber(ConsignmentDocumentType::Titip, $date),
            'type' => ConsignmentDocumentType::Titip,
            'outlet_id' => $this->outlet->id,
            'area_id' => $this->area->id,
            'created_by' => $by->id,
            'document_date' => $date,
            'status' => ConsignmentStatus::MenungguValidasi,
        ]);

        foreach ($items as $productId => $quantity) {
            $product = Product::findOrFail($productId);
            ConsignmentDocumentItem::create([
                'document_id' => $document->id,
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => (int) $product->selling_price,
                'line_total' => $quantity * (int) $product->selling_price,
            ]);
        }

        $document->update(['total' => $document->items()->sum('line_total')]);

        return $document->fresh();
    }

    public function test_asm_titip_is_validated_immediately_and_updates_both_stocks(): void
    {
        $document = $this->service->createTitip(
            $this->asm, $this->outlet, [$this->teh->id => 3, $this->kopi->id => 2], notes: '  Titip baru  ',
        );

        $this->assertSame('KSG-20261120-0001', $document->number);
        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->status);
        $this->assertSame(ConsignmentDocumentType::Titip, $document->type);
        $this->assertSame('Titip baru', $document->notes);
        $this->assertSame(3 * 48000 + 2 * 12500, $document->total);
        $this->assertSame([$this->asm->id, $this->asm->id], [$document->created_by, $document->validated_by]);
        $this->assertNotNull($document->validated_at);

        $teh = $document->items->firstWhere('product_id', $this->teh->id);
        $this->assertSame([3, 48000, 144000], [$teh->quantity, $teh->unit_price, $teh->line_total]);

        $this->assertSame([7, 3], [$this->qty($this->teh), $this->qty($this->kopi)]);
        $this->assertSame(3, (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->where('product_id', $this->teh->id)->value('quantity'));
        $this->assertSame(48000, (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->where('product_id', $this->teh->id)->value('unit_price'));

        $movement = StockMovement::where('type', StockMovementType::KonsinyasiTitip->value)
            ->where('product_id', $this->teh->id)->sole();
        $this->assertSame([-3, 7, $document->getMorphClass(), $document->id], [
            $movement->quantity, $movement->balance_after, $movement->reference_type, $movement->reference_id,
        ]);

        // Snapshot harga: perubahan harga produk tidak mengubah item dokumen.
        $this->teh->update(['selling_price' => 60000]);
        $this->assertSame(48000, $teh->fresh()->unit_price);
    }

    public function test_sales_titip_stays_pending_and_reserves_area_stock(): void
    {
        $document = $this->service->createTitip($this->sales, $this->outlet, [$this->teh->id => 4]);
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->status);
        $this->assertSame(6, $this->service->availableAreaStock($this->area->id)[$this->teh->id]);
        $this->assertSame(10, $this->qty($this->teh), 'belum divalidasi, stok area belum dipotong');
        $this->assertSame(0, (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->count());

        // Order pending Sales juga mengurangi stok tersedia.
        app(OrderService::class)->create($this->sales, $this->outlet, [$this->teh->id => 2]);
        $this->assertSame(4, $this->service->availableAreaStock($this->area->id)[$this->teh->id]);

        $this->service->cancel($document, $this->sales, 'Salah input');
        $this->assertSame(8, $this->service->availableAreaStock($this->area->id)[$this->teh->id]);
    }

    public function test_validate_fails_atomically_when_stock_is_short(): void
    {
        $document = $this->pendingTitip($this->sales, [$this->teh->id => 2, $this->kopi->id => 5]);
        $this->stock($this->kopi, -3);

        try {
            $this->service->validate($document, $this->asm);
            $this->fail('Validasi seharusnya gagal karena stok kopi kurang.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Kopi Sachet', $e->errors()['stock'][0]);
        }

        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->refresh()->status);
        $this->assertSame([10, 2], [$this->qty($this->teh), $this->qty($this->kopi)], 'stok teh tidak ikut terpotong');
        $this->assertSame(0, StockMovement::where('type', StockMovementType::KonsinyasiTitip->value)->count());
        $this->assertSame(0, (int) ConsignmentStock::count());
    }

    public function test_cancel_and_reject_only_from_pending(): void
    {
        $a = $this->pendingTitip($this->sales, [$this->teh->id => 1], 'KSG-20261120-0091');
        $b = $this->pendingTitip($this->sales, [$this->teh->id => 1], 'KSG-20261120-0092');

        $this->service->reject($a, $this->asm, 'Harga belum sesuai');
        $this->assertSame([ConsignmentStatus::Ditolak, 'Harga belum sesuai'], [$a->refresh()->status, $a->rejection_note]);

        $this->service->cancel($b, $this->sales, 'Salah input');
        $this->assertSame([ConsignmentStatus::Dibatalkan, $this->sales->id], [$b->refresh()->status, $b->cancelled_by]);

        try {
            $this->service->cancel($a, $this->sales, 'lagi');
            $this->fail('Dokumen ditolak tidak bisa dibatalkan.');
        } catch (ValidationException) {
            // ok
        }

        try {
            $this->service->cancel($b, $this->asm, 'bukan pembuat');
            $this->fail('Hanya pembuat yang bisa membatalkan.');
        } catch (ValidationException) {
            // ok
        }
    }

    public function test_available_stock_subtracts_pending_lapor_and_retur(): void
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 8]);
        $this->assertSame(8, $this->service->availableStock($this->outlet, $this->teh));

        $date = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString();
        $lapor = ConsignmentDocument::create([
            'number' => ConsignmentDocument::nextNumber(ConsignmentDocumentType::Lapor, $date),
            'type' => ConsignmentDocumentType::Lapor,
            'outlet_id' => $this->outlet->id,
            'area_id' => $this->area->id,
            'created_by' => $this->asm->id,
            'document_date' => $date,
            'status' => ConsignmentStatus::MenungguValidasi,
            'total' => 3 * 48000,
        ]);
        ConsignmentDocumentItem::create([
            'document_id' => $lapor->id,
            'product_id' => $this->teh->id,
            'quantity' => 3,
            'unit_price' => 48000,
            'line_total' => 3 * 48000,
            'condition' => null,
        ]);
        $this->assertSame(5, $this->service->availableStock($this->outlet, $this->teh));

        $retur = ConsignmentDocument::create([
            'number' => ConsignmentDocument::nextNumber(ConsignmentDocumentType::Retur, $date),
            'type' => ConsignmentDocumentType::Retur,
            'outlet_id' => $this->outlet->id,
            'area_id' => $this->area->id,
            'created_by' => $this->asm->id,
            'document_date' => $date,
            'status' => ConsignmentStatus::MenungguValidasi,
            'total' => 0,
        ]);
        ConsignmentDocumentItem::create([
            'document_id' => $retur->id,
            'product_id' => $this->teh->id,
            'quantity' => 9,
            'unit_price' => 48000,
            'line_total' => 0,
            'condition' => ConsignmentCondition::Baik,
        ]);
        $this->assertSame(0, $this->service->availableStock($this->outlet, $this->teh));
    }

    public function test_rejects_invalid_items_and_unapproved_product(): void
    {
        $pending = Product::factory()->pending()->create();
        $this->stock($pending, 10);

        foreach ([[$this->teh->id => 11], [$this->teh->id => 0], [$pending->id => 1], []] as $items) {
            try {
                $this->service->createTitip($this->asm, $this->outlet, $items);
                $this->fail('Seharusnya ditolak: '.json_encode($items));
            } catch (ValidationException) {
                // ok
            }
        }

        $this->assertSame(0, ConsignmentDocument::count());
        $this->assertSame(10, $this->qty($this->teh));
    }

    // ------------------------------------------------------------------
    // Langkah 2: Lapor terjual, Retur, Pembayaran
    // ------------------------------------------------------------------

    private function proof(): UploadedFile
    {
        return UploadedFile::fake()->image('nota.jpg', 640, 480);
    }

    /** Titip 8 teh (48.000) + 4 kopi (12.500), lalu lapor 5 teh => tagihan 240.000. */
    private function billOutlet(): ConsignmentDocument
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 8, $this->kopi->id => 4]);

        return $this->service->createLapor($this->asm, $this->outlet, [$this->teh->id => 5]);
    }

    public function test_lapor_reduces_consignment_stock_and_adds_receivable(): void
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 8]);
        // Harga produk naik setelah titip: lapor tetap memakai harga titip terakhir (48.000).
        $this->teh->update(['selling_price' => 60000]);

        $lapor = $this->service->createLapor($this->asm, $this->outlet, [$this->teh->id => 5], notes: ' Terjual minggu ini ');

        $this->assertSame('KSL-20261120-0001', $lapor->number);
        $this->assertSame(ConsignmentDocumentType::Lapor, $lapor->type);
        $this->assertSame(ConsignmentStatus::Tervalidasi, $lapor->status);
        $this->assertSame('Terjual minggu ini', $lapor->notes);
        $this->assertSame(5 * 48000, $lapor->total);
        $this->assertSame([5, 48000], [$lapor->items->first()->quantity, $lapor->items->first()->unit_price]);

        $this->assertSame(3, (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->value('quantity'));
        $this->assertSame(2, $this->qty($this->teh), 'lapor tidak mengubah stok area');
        $this->assertSame(240000, $this->service->receivable($this->outlet));
        $this->assertSame(240000, $this->service->outstanding($this->outlet));
        $this->assertSame(240000, $this->outlet->fresh()->consignment_receivable);
    }

    public function test_sales_lapor_waits_and_reserves_consignment_stock(): void
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 8]);
        $lapor = $this->service->createLapor($this->sales, $this->outlet, [$this->teh->id => 6]);

        $this->assertSame(ConsignmentStatus::MenungguValidasi, $lapor->status);
        $this->assertSame(0, $this->service->receivable($this->outlet), 'belum tervalidasi, belum jadi tagihan');
        $this->assertSame(2, $this->service->availableStock($this->outlet, $this->teh));

        $this->service->validate($lapor, $this->asm);
        $this->assertSame(2, (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->value('quantity'));
        $this->assertSame(6 * 48000, $this->service->receivable($this->outlet));
    }

    public function test_retur_good_goes_back_to_area_stock_damaged_does_not(): void
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 8, $this->kopi->id => 4]);
        $this->assertSame([2, 1], [$this->qty($this->teh), $this->qty($this->kopi)]);

        $retur = $this->service->createRetur($this->asm, $this->outlet, [
            $this->teh->id => ['qty' => 3, 'condition' => 'baik'],
            $this->kopi->id => ['qty' => 2, 'condition' => 'rusak'],
        ], '  Tidak laku  ');

        $this->assertSame('KSR-20261120-0001', $retur->number);
        $this->assertSame(ConsignmentStatus::Tervalidasi, $retur->status);
        $this->assertSame('Tidak laku', $retur->reason);
        $this->assertSame(3 * 48000 + 2 * 12500, $retur->total);
        $this->assertSame(2 * 12500, $retur->loss_total);
        $this->assertSame(ConsignmentCondition::Rusak, $retur->items->firstWhere('product_id', $this->kopi->id)->condition);

        // Stok konsinyasi outlet berkurang untuk keduanya.
        $left = ConsignmentStock::where('outlet_id', $this->outlet->id)->pluck('quantity', 'product_id');
        $this->assertSame([5, 2], [(int) $left[$this->teh->id], (int) $left[$this->kopi->id]]);

        // Baik kembali ke stok area lewat mutasi konsinyasi_kembali; rusak tidak.
        $this->assertSame([5, 1], [$this->qty($this->teh), $this->qty($this->kopi)]);
        $movement = StockMovement::where('type', StockMovementType::KonsinyasiKembali->value)->sole();
        $this->assertSame([$this->teh->id, 3, $retur->getMorphClass(), $retur->id], [
            $movement->product_id, $movement->quantity, $movement->reference_type, $movement->reference_id,
        ]);

        // Retur tidak menambah tagihan.
        $this->assertSame(0, $this->service->receivable($this->outlet));
    }

    public function test_retur_requires_reason_and_condition(): void
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 2]);

        foreach ([
            [[$this->teh->id => ['qty' => 1, 'condition' => 'baik']], ' '],
            [[$this->teh->id => ['qty' => 1]], 'Tidak laku'],
            [[$this->teh->id => ['qty' => 1, 'condition' => 'hilang']], 'Tidak laku'],
            [[$this->teh->id => 1], 'Tidak laku'],
        ] as [$items, $reason]) {
            try {
                $this->service->createRetur($this->asm, $this->outlet, $items, $reason);
                $this->fail('Seharusnya ditolak: '.json_encode([$items, $reason]));
            } catch (ValidationException) {
                // ok
            }
        }

        $this->assertSame(0, ConsignmentDocument::type(ConsignmentDocumentType::Retur)->count());
    }

    public function test_quantity_over_available_stock_is_rejected_atomically(): void
    {
        $this->service->createTitip($this->asm, $this->outlet, [$this->teh->id => 3, $this->kopi->id => 2]);

        $cases = [
            fn () => $this->service->createLapor($this->asm, $this->outlet, [$this->teh->id => 3, $this->kopi->id => 3]),
            fn () => $this->service->createRetur($this->asm, $this->outlet, [
                $this->teh->id => ['qty' => 1, 'condition' => 'baik'],
                $this->kopi->id => ['qty' => 5, 'condition' => 'rusak'],
            ], 'Rusak'),
            // Produk yang tidak pernah dititipkan.
            fn () => $this->service->createLapor($this->asm, $this->outlet, [Product::factory()->create()->id => 1]),
        ];

        foreach ($cases as $case) {
            try {
                $case();
                $this->fail('Seharusnya ditolak karena melebihi stok konsinyasi.');
            } catch (ValidationException) {
                // ok
            }
        }

        $left = ConsignmentStock::where('outlet_id', $this->outlet->id)->pluck('quantity', 'product_id');
        $this->assertSame([3, 2], [(int) $left[$this->teh->id], (int) $left[$this->kopi->id]], 'tidak ada perubahan sebagian');
        $this->assertSame(1, ConsignmentDocument::count(), 'hanya dokumen titip');
        $this->assertSame(0, StockMovement::where('type', StockMovementType::KonsinyasiKembali->value)->count());

        // Lapor pending Sales mengurangi stok yang boleh dilaporkan ASM.
        $this->service->createLapor($this->sales, $this->outlet, [$this->teh->id => 2]);
        try {
            $this->service->createLapor($this->asm, $this->outlet, [$this->teh->id => 2]);
            $this->fail('Tersedia hanya 1 setelah lapor pending Sales.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('tersedia 1', $e->errors()["items.{$this->teh->id}"][0]);
        }
    }

    public function test_payment_cannot_exceed_outstanding(): void
    {
        Storage::fake(ConsignmentService::disk());

        try {
            $this->service->createPayment($this->asm, $this->outlet, 1000, '2026-11-20', 'tunai', $this->proof());
            $this->fail('Outlet tanpa tagihan tidak bisa dibayar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $this->billOutlet(); // tagihan 240.000

        // Pembayaran Sales menunggu validasi mengurangi sisa yang boleh dibayar.
        $pending = $this->service->createPayment($this->sales, $this->outlet, 40000, '2026-11-20', 'transfer', $this->proof());
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $pending->status);
        $this->assertSame(240000, $this->service->receivable($this->outlet));
        $this->assertSame(200000, $this->service->outstanding($this->outlet));

        foreach ([
            [200001, '2026-11-20', 'tunai', 'amount'],
            [0, '2026-11-20', 'tunai', 'amount'],
            [1000, '2026-11-21', 'tunai', 'paid_at'],
            [1000, '2026-11-20', 'cek', 'method'],
        ] as [$amount, $date, $method, $key]) {
            try {
                $this->service->createPayment($this->asm, $this->outlet, $amount, $date, $method, $this->proof());
                $this->fail("Seharusnya ditolak ({$key}).");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
            }
        }

        $this->assertSame(1, ConsignmentPayment::count());
        // Bukti dari pembayaran yang gagal tidak tertinggal di disk.
        $this->assertCount(1, Storage::disk(ConsignmentService::disk())->allFiles('consignment-payments'));
    }

    public function test_installments_until_paid_off(): void
    {
        Storage::fake(ConsignmentService::disk());
        $this->billOutlet(); // tagihan 240.000

        $first = $this->service->createPayment($this->asm, $this->outlet, 100000, '2026-11-19', 'tunai', $this->proof(), ' Cicilan 1 ');
        $this->assertSame('KSP-20261120-0001', $first->number);
        $this->assertSame(ConsignmentStatus::Tervalidasi, $first->status);
        $this->assertSame([$this->asm->id, 'Cicilan 1', '2026-11-19'], [$first->validated_by, $first->notes, $first->paid_at->toDateString()]);
        $this->assertNotNull($first->proof_path);
        Storage::disk(ConsignmentService::disk())->assertExists($first->proof_path);
        $this->assertSame(140000, $this->service->outstanding($this->outlet));

        $this->service->createPayment($this->asm, $this->outlet, 90000, '2026-11-20', 'transfer', $this->proof());
        $this->assertSame(50000, $this->service->receivable($this->outlet));

        $this->service->createPayment($this->asm, $this->outlet, 50000, '2026-11-20', 'tunai', $this->proof());
        $this->assertSame([0, 0], [$this->service->receivable($this->outlet), $this->service->outstanding($this->outlet)]);

        $summary = $this->service->outletSummary($this->outlet);
        $this->assertSame([240000, 240000, 0], [$summary['billed'], $summary['paid'], $summary['outstanding']]);

        try {
            $this->service->createPayment($this->asm, $this->outlet, 1, '2026-11-20', 'tunai', $this->proof());
            $this->fail('Tagihan sudah lunas.');
        } catch (ValidationException) {
            // ok
        }
    }

    public function test_cancel_pending_payment_frees_outstanding(): void
    {
        Storage::fake(ConsignmentService::disk());
        $this->billOutlet();

        $pending = $this->service->createPayment($this->sales, $this->outlet, 240000, '2026-11-20', 'tunai', $this->proof());
        $this->assertSame(0, $this->service->outstanding($this->outlet));

        $this->service->cancelPayment($pending, $this->sales, 'Salah input');
        $this->assertSame(ConsignmentStatus::Dibatalkan, $pending->refresh()->status);
        $this->assertSame(240000, $this->service->outstanding($this->outlet));
    }
}
