<?php

namespace Tests\Unit;

use App\Enums\StockMovementType;
use App\Enums\StockStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Area;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $service;

    private Product $product;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(StockService::class);
        $this->product = Product::factory()->create(['min_stock' => 10]);
        $this->area = Area::factory()->create();
    }

    public function test_creates_product_stock_row_when_missing_and_records_balance_after(): void
    {
        $this->assertSame(0, ProductStock::count());
        $user = User::factory()->logistik()->create();

        $first = $this->service->apply($this->product, $this->area, 30, StockMovementType::StokMasuk, 'Stok awal', by: $user);

        $stock = ProductStock::sole();
        $this->assertSame([$this->product->id, $this->area->id, 30], [$stock->product_id, $stock->area_id, $stock->quantity]);
        $this->assertSame(30, $first->balance_after);
        $this->assertSame(StockMovementType::StokMasuk, $first->type);
        $this->assertSame($user->id, $first->created_by);
        $this->assertNotNull($first->created_at);

        $second = $this->service->apply($this->product, $this->area, -12, 'penyesuaian');

        $this->assertSame(18, $second->balance_after);
        $this->assertSame(-12, $second->quantity);
        $this->assertSame(18, $stock->refresh()->quantity);
        $this->assertSame(1, ProductStock::count(), 'tidak membuat baris stok ganda');
        $this->assertSame(2, StockMovement::count());
    }

    public function test_rejects_negative_final_balance_without_changing_anything(): void
    {
        $this->service->apply($this->product, $this->area, 5, StockMovementType::StokMasuk);

        try {
            $this->service->apply($this->product, $this->area, -6, StockMovementType::Order);
            $this->fail('Seharusnya ditolak.');
        } catch (InsufficientStockException $e) {
            $this->assertSame(5, $e->available);
            $this->assertStringContainsString('Stok tidak cukup', $e->getMessage());
        }

        $this->assertSame(5, ProductStock::sole()->quantity);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_rejects_stock_out_when_no_stock_row_exists(): void
    {
        $this->expectException(InsufficientStockException::class);

        $this->service->apply($this->product, $this->area, -1, StockMovementType::Order);
    }

    public function test_zero_quantity_is_invalid(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->apply($this->product, $this->area, 0, StockMovementType::Penyesuaian);
    }

    public function test_stock_is_per_area(): void
    {
        $other = Area::factory()->create();
        $this->service->apply($this->product, $this->area, 20, StockMovementType::StokMasuk);
        $this->service->apply($this->product, $other, 3, StockMovementType::StokMasuk);

        $this->assertSame(23, $this->product->fresh()->total_stock);
        $this->assertSame(StockStatus::Aman, $this->product->fresh()->stockStatusFor($this->area->id));
        $this->assertSame(StockStatus::Menipis, $this->product->fresh()->stockStatusFor($other->id));
        // Semua area: status terburuk di area aktif (bukan dari total 23).
        $this->assertSame(StockStatus::Menipis, $this->product->fresh()->stockStatusFor());
        $this->assertSame(['status' => StockStatus::Menipis, 'areas' => 1], $this->product->fresh()->stockSummary([$this->area->id, $other->id]));
        $this->assertSame(['status' => StockStatus::Aman, 'areas' => 1], $this->product->fresh()->stockSummary([$this->area->id]));
    }

    public function test_stock_status_rules(): void
    {
        $this->assertSame(StockStatus::Habis, StockStatus::for(0, 10));
        $this->assertSame(StockStatus::Habis, StockStatus::for(-1, 10));
        $this->assertSame(StockStatus::Menipis, StockStatus::for(1, 10));
        $this->assertSame(StockStatus::Menipis, StockStatus::for(10, 10));
        $this->assertSame(StockStatus::Aman, StockStatus::for(11, 10));
        $this->assertSame(StockStatus::Aman, StockStatus::for(1, 0));

        $this->service->apply($this->product, $this->area, 10, StockMovementType::StokMasuk);
        $this->assertSame(StockStatus::Menipis, ProductStock::with('product')->sole()->status);
    }

    public function test_sku_is_generated_when_empty_and_unique(): void
    {
        Product::factory()->create(['sku' => 'PRD-0005']);
        $auto = Product::factory()->create();
        $manual = Product::factory()->create(['sku' => 'ABC-1']);

        $this->assertMatchesRegularExpression('/^PRD-\d{4}$/', $this->product->sku);
        $this->assertSame('PRD-0006', $auto->sku);
        $this->assertSame('ABC-1', $manual->sku);
        $this->assertSame('Dus isi 24', $auto->unit_label);
        $this->assertSame('Rp 48.000', Product::rupiah($auto->selling_price));
    }
}
