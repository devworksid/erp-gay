<?php

namespace Tests\Feature\Asm;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentStock;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use App\Services\ConsignmentService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Konsinyasi (ASM): halaman utama, Titip manual & dari kunjungan, riwayat, detail,
 * stok per outlet, batasan area/pemilik, role. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class ConsignmentTest extends TestCase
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
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara', 'area_id' => null]);
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id, 'area_id' => $this->kota->id,
            'start_date' => '2026-11-01', 'end_date' => null,
        ]);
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
            ->from(route('asm.consignments.titip.create.form', $outlet))
            ->post(route('asm.consignments.titip.store', $outlet), ['items' => $items] + $extra);
    }

    private function stockQty(): int
    {
        return (int) ProductStock::where('product_id', $this->teh->id)->where('area_id', $this->kota->id)->value('quantity');
    }

    private function pendingDocument(User $by, ?Outlet $outlet = null, string $number = 'KSG-20261120-0100'): ConsignmentDocument
    {
        $outlet ??= $this->outlet;
        $document = ConsignmentDocument::create([
            'number' => $number,
            'type' => ConsignmentDocumentType::Titip,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'created_by' => $by->id,
            'document_date' => '2026-11-20',
            'status' => ConsignmentStatus::MenungguValidasi,
            'total' => 48000,
        ]);
        ConsignmentDocumentItem::create([
            'document_id' => $document->id,
            'product_id' => $this->teh->id,
            'quantity' => 1,
            'unit_price' => 48000,
            'line_total' => 48000,
        ]);

        return $document;
    }

    public function test_main_pages_and_manual_titip_work(): void
    {
        $this->actingAs($this->asm)->get(route('asm.consignments.index'))
            ->assertOk()->assertSee('Konsinyasi', false)->assertSee('Kelola barang titipan di outlet area Anda.')
            ->assertSee('Stok konsinyasi')->assertSee('Riwayat dokumen')->assertSee(route('asm.consignments.titip.create'), false);
        $this->actingAs($this->asm)->get(route('asm.consignments.titip.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->asm)->get(route('asm.consignments.titip.create.form', $this->outlet))
            ->assertOk()->assertSee('Teh Botol', false)->assertSee('Simpan Titip')->assertSee('Nilai Rp 0')
            ->assertDontSee('Titip dari kunjungan');

        $response = $this->store([$this->teh->id => 3], extra: ['notes' => 'Titip baru']);
        $document = ConsignmentDocument::sole();
        $response->assertRedirect(route('asm.consignments.documents.show', $document))
            ->assertSessionHas('success', 'Dokumen KSG-20261120-0001 berhasil dibuat dan langsung tervalidasi.');

        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->status);
        $this->assertSame(144000, $document->total);
        $this->assertSame(7, $this->stockQty());
        $this->assertSame(3, (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->value('quantity'));

        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $document))
            ->assertOk()->assertSee('KSG-20261120-0001')->assertSee('Tervalidasi')->assertSee('Rp 144.000')
            ->assertDontSee('Batalkan titip');
        // Riwayat titip lama diarahkan ke riwayat dokumen dengan filter jenis titip.
        $this->actingAs($this->asm)->get(route('asm.consignments.titip', ['q' => '0001']))
            ->assertRedirect(route('asm.consignments.documents', ['jenis' => 'titip', 'q' => '0001']));
        $this->actingAs($this->asm)->get(route('asm.consignments.documents', ['jenis' => 'titip']))
            ->assertOk()->assertSee('KSG-20261120-0001')->assertSee('Rp 144.000');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents', ['q' => '0001']))
            ->assertOk()->assertSee('KSG-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents', ['q' => 'tidak-ada']))
            ->assertOk()->assertDontSee('KSG-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents', ['jenis' => 'lapor']))
            ->assertOk()->assertDontSee('KSG-20261120-0001');
    }

    public function test_titip_from_running_visit_is_linked_and_shown(): void
    {
        $visit = Visit::factory()->create(['user_id' => $this->asm->id, 'outlet_id' => $this->outlet->id]);

        $this->actingAs($this->asm)->get(route('asm.visits.index'))->assertOk()->assertSee('Titip Barang');
        $this->actingAs($this->asm)->get(route('asm.visits.titip', $visit))
            ->assertRedirect(route('asm.consignments.titip.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]));
        $this->actingAs($this->asm)->get(route('asm.consignments.titip.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]))
            ->assertOk()->assertSee('Titip dari kunjungan 10.00');

        $this->store([$this->teh->id => 2], extra: ['visit_id' => $visit->id])->assertSessionHasNoErrors();
        $document = ConsignmentDocument::sole();
        $this->assertSame($visit->id, $document->visit_id);

        $this->actingAs($this->asm)->get(route('asm.visits.index'))->assertOk()->assertSee('KSG-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.visits.report', $visit))->assertOk()->assertSee('KSG-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.visits.show', $visit))->assertOk()->assertSee('KSG-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $document))
            ->assertOk()->assertSee('Kunjungan 10.00');

        $visit->update(['status' => 'selesai', 'check_out_at' => now()]);
        $this->actingAs($this->asm)->get(route('asm.visits.titip', $visit))
            ->assertRedirect(route('asm.visits.show', $visit));
        $this->store([$this->teh->id => 1], extra: ['visit_id' => $visit->id])->assertSessionHasErrors('visit');
    }

    public function test_stock_pages_and_pending_mark_on_form(): void
    {
        $this->store([$this->teh->id => 2])->assertSessionHasNoErrors();

        // Outlet di area lain yang punya stok konsinyasi tidak boleh tampil.
        $outside = Outlet::factory()->create(['name' => 'Toko Luar Area', 'area_id' => Area::factory()->create()->id]);
        ConsignmentStock::create(['outlet_id' => $outside->id, 'product_id' => $this->teh->id, 'quantity' => 4, 'unit_price' => 48000]);

        $this->actingAs($this->asm)->get(route('asm.consignments.stock'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertSee(route('asm.consignments.stock.show', $this->outlet), false)
            ->assertDontSee('Toko Luar Area')->assertDontSee(route('asm.consignments.stock.show', $outside), false);
        $this->actingAs($this->asm)->get(route('asm.consignments.stock.show', $this->outlet))
            ->assertOk()->assertSee('Sisa stok titipan')->assertSee('Teh Botol', false)
            ->assertSee('KSG-20261120-0001')->assertSee('Rp 96.000');
        $this->actingAs($this->asm)->get(route('asm.consignments.titip.create.form', $this->outlet))
            ->assertOk()->assertSee('Sudah dititipkan', false)->assertSee('\u0022consigned\u0022:2', false);
    }

    public function test_quantity_and_outside_area_are_rejected(): void
    {
        $this->store([$this->teh->id => 11])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->store([])->assertSessionHasErrors('items');

        // Atomik: satu item cukup + satu item melebihi stok -> tidak ada perubahan sebagian.
        $kopi = Product::factory()->create(['name' => 'Kopi Sachet', 'selling_price' => 12500]);
        app(StockService::class)->apply($kopi, $this->kota, 2, StockMovementType::StokMasuk);
        $this->store([$this->teh->id => 3, $kopi->id => 5])->assertSessionHasErrors("items.{$kopi->id}");
        $this->assertSame(10, $this->stockQty());
        $this->assertSame(0, ConsignmentStock::count());
        $this->assertSame(0, \App\Models\StockMovement::where('type', StockMovementType::KonsinyasiTitip->value)->count());

        $outside = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        $inactive = Outlet::factory()->create(['area_id' => $this->kota->id, 'is_active' => false]);
        foreach ([$outside, $inactive] as $outlet) {
            $this->actingAs($this->asm)->get(route('asm.consignments.titip.create.form', $outlet))->assertNotFound();
            $this->store([$this->teh->id => 1], $outlet)->assertNotFound();
            $this->actingAs($this->asm)->get(route('asm.consignments.stock.show', $outlet))->assertNotFound();
        }
        $this->actingAs($this->asm)->get(route('asm.consignments.stock', ['area' => $outside->area_id]))->assertNotFound();
        $this->assertSame(0, ConsignmentDocument::count());
    }

    public function test_document_of_other_user_is_404_and_cancel_only_pending(): void
    {
        $otherAsm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create([
            'asm_id' => $otherAsm->id, 'area_id' => $this->kota->id,
            'start_date' => '2026-11-01', 'end_date' => null,
        ]);
        $other = $this->pendingDocument($otherAsm, $this->outlet, 'KSG-20261120-0098');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $other))->assertNotFound();
        $this->actingAs($this->asm)->post(route('asm.consignments.documents.cancel', $other), ['reason' => 'x'])->assertNotFound();

        $this->store([$this->teh->id => 1]);
        $validated = ConsignmentDocument::where('created_by', $this->asm->id)->firstOrFail();
        $this->actingAs($this->asm)->post(route('asm.consignments.documents.cancel', $validated), ['reason' => 'Batal'])
            ->assertSessionHasErrors('document');

        $pending = $this->pendingDocument($this->asm);
        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $pending))
            ->assertOk()->assertSee('Batalkan titip');
        $this->actingAs($this->asm)->post(route('asm.consignments.documents.cancel', $pending), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->asm)->post(route('asm.consignments.documents.cancel', $pending), ['reason' => 'Outlet batal'])
            ->assertRedirect(route('asm.consignments.documents.show', $pending));

        $this->assertSame(
            [ConsignmentStatus::Dibatalkan, 'Outlet batal'],
            [$pending->refresh()->status, $pending->cancel_reason],
        );
        $this->assertSame(ConsignmentStatus::Tervalidasi, $validated->refresh()->status);
    }

    public function test_pending_document_is_reserved_and_other_roles_are_forbidden(): void
    {
        $sales = User::factory()->withArea($this->kota)->create(['asm_id' => $this->asm->id]);
        app(ConsignmentService::class)->createTitip($sales, $this->outlet, [$this->teh->id => 8]);
        $this->store([$this->teh->id => 3])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->assertSame(0, ConsignmentDocument::where('created_by', $this->asm->id)->count());

        foreach ([User::factory()->master()->create(), User::factory()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.consignments.index'))->assertForbidden();
            $this->actingAs($user)->get(route('asm.consignments.stock'))->assertForbidden();
            $this->store([$this->teh->id => 1], as: $user)->assertForbidden();
        }
    }
}
