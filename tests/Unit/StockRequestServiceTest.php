<?php

namespace Tests\Unit;

use App\Enums\RequestStatus;
use App\Enums\StockMovementType;
use App\Enums\StockRequestType;
use App\Models\Area;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockRequestService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockRequestServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockRequestService $service;

    private User $logistik;

    private Product $product;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->service = app(StockRequestService::class);
        $this->logistik = User::factory()->logistik()->create();
        $this->product = Product::factory()->create();
        $this->area = Area::factory()->create();
    }

    /** @return array<string, string> field => pesan pertama */
    private function errors(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return array_map(fn ($m) => $m[0], $e->errors());
        }
        $this->fail('ValidationException tidak dilempar.');
    }

    public function test_submit_input_records_stock_at_request_without_changing_stock(): void
    {
        app(StockService::class)->apply($this->product, $this->area, 30, StockMovementType::StokMasuk);
        $file = UploadedFile::fake()->image('surat-jalan.jpg');

        $request = $this->service->submitInput($this->product, $this->area, 24, '  Barang datang dari supplier.  ', $this->logistik, $file);

        $this->assertSame(StockRequestType::Input, $request->type);
        $this->assertSame(RequestStatus::Pending, $request->status);
        $this->assertSame(24, $request->quantity);
        $this->assertSame(30, $request->stock_at_request);
        $this->assertSame('Barang datang dari supplier.', $request->reason);
        $this->assertSame($this->logistik->id, $request->submitted_by);
        Storage::disk('public')->assertExists($request->attachment_path);
        $this->assertStringStartsWith(StockRequest::ATTACHMENT_DIR.'/', $request->attachment_path);
        // Stok belum berubah.
        $this->assertSame(30, StockRequestService::currentStock($this->product->id, $this->area->id));
        $this->assertSame(1, StockMovement::count());
    }

    public function test_stock_at_request_is_zero_without_stock_row(): void
    {
        $request = $this->service->submitEdit($this->product, $this->area, 12, 'Hasil stock opname.', $this->logistik);

        $this->assertSame(StockRequestType::Edit, $request->type);
        $this->assertSame(0, $request->stock_at_request);
        $this->assertSame(12, $request->quantity);
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function badQuantities(): array
    {
        return [
            'input nol' => ['input', 0, 'Jumlah stok masuk harus lebih dari 0.'],
            'input negatif' => ['input', -5, 'Jumlah stok masuk harus lebih dari 0.'],
            'edit negatif' => ['edit', -1, 'Stok baru tidak boleh kurang dari 0.'],
            'edit sama' => ['edit', 0, 'Stok baru sama dengan stok saat ini.'],
        ];
    }

    #[DataProvider('badQuantities')]
    public function test_quantity_rules(string $type, int $qty, string $message): void
    {
        $errors = $this->errors(fn () => $type === 'input'
            ? $this->service->submitInput($this->product, $this->area, $qty, 'Alasan cukup.', $this->logistik)
            : $this->service->submitEdit($this->product, $this->area, $qty, 'Alasan cukup.', $this->logistik));

        $this->assertSame($message, $errors['quantity']);
        $this->assertSame(0, StockRequest::count());
    }

    public function test_edit_to_zero_is_allowed_when_stock_exists(): void
    {
        app(StockService::class)->apply($this->product, $this->area, 4, StockMovementType::StokMasuk);

        $this->assertSame(0, $this->service->submitEdit($this->product, $this->area, 0, 'Semua rusak.', $this->logistik)->quantity);
    }

    public function test_product_area_submitter_and_reason_rules(): void
    {
        $pending = Product::factory()->pending()->create();
        $inactive = Product::factory()->inactive()->create();
        $deleted = Product::factory()->create();
        $deleted->delete();
        $closedArea = Area::factory()->create(['is_active' => false]);
        $asm = User::factory()->asm()->create();

        foreach ([$pending, $inactive, $deleted] as $product) {
            $this->assertSame('Produk harus sudah disetujui dan aktif.',
                $this->errors(fn () => $this->service->submitInput($product, $this->area, 1, 'Alasan cukup.', $this->logistik))['product_id']);
        }
        $this->assertSame('Area tidak aktif.', $this->errors(fn () => $this->service->submitInput($this->product, $closedArea, 1, 'Alasan cukup.', $this->logistik))['area_id']);
        $this->assertSame('Hanya akun Logistik yang bisa mengajukan stok.', $this->errors(fn () => $this->service->submitInput($this->product, $this->area, 1, 'Alasan cukup.', $asm))['submitted_by']);
        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->service->submitInput($this->product, $this->area, 1, '  ', $this->logistik)));
        $this->assertSame(0, StockRequest::count());
    }

    public function test_one_pending_request_per_product_area_and_type(): void
    {
        $file = UploadedFile::fake()->image('a.jpg');
        $this->service->submitInput($this->product, $this->area, 5, 'Pertama.', $this->logistik);

        $errors = $this->errors(fn () => $this->service->submitInput($this->product, $this->area, 7, 'Kedua kali.', $this->logistik, $file));
        $this->assertStringContainsString('Masih ada pengajuan input stok', $errors['product_id']);
        // Lampiran pengajuan yang gagal tidak tertinggal.
        $this->assertSame([], Storage::disk('public')->allFiles(StockRequest::ATTACHMENT_DIR));

        // Jenis lain, area lain, atau setelah diputuskan -> boleh.
        $this->service->submitEdit($this->product, $this->area, 9, 'Koreksi.', $this->logistik);
        $this->service->submitInput($this->product, Area::factory()->create(), 5, 'Area lain.', $this->logistik);
        StockRequest::query()->update(['status' => 'rejected']);
        $this->service->submitInput($this->product, $this->area, 5, 'Diajukan ulang.', $this->logistik);

        $this->assertSame(4, StockRequest::count());
    }
}
