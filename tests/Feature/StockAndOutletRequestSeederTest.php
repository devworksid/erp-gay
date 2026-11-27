<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockRequestService;
use Database\Seeders\StockAndOutletRequestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAndOutletRequestSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_warns_when_data_is_missing(): void
    {
        $this->artisan('db:seed', ['--class' => StockAndOutletRequestSeeder::class])
            ->expectsOutputToContain('Belum ada:')
            ->assertExitCode(0);

        $this->assertSame(0, StockRequest::count());
    }

    public function test_seeds_requests_through_services_and_is_rerunnable(): void
    {
        User::factory()->logistik()->create();
        User::factory()->asm()->create();
        $area = Area::factory()->create();
        Area::factory()->create();
        Product::factory()->count(5)->create();
        Outlet::factory()->count(2)->create(['area_id' => $area->id]);

        $this->seed(StockAndOutletRequestSeeder::class);

        $this->assertSame(3, StockRequest::where('type', 'input')->count());
        $this->assertSame(2, StockRequest::where('type', 'edit')->count());
        $this->assertSame(2, OutletChangeRequest::count());
        $this->assertSame(1, OutletChangeRequest::all()->filter->changesLocation()->count());

        // Salah satu edit stok: stok berubah setelah diajukan.
        $drifted = StockRequest::where('type', 'edit')->get()
            ->filter(fn (StockRequest $r) => StockRequestService::currentStock($r->product_id, $r->area_id) !== $r->stock_at_request);
        $this->assertCount(1, $drifted);

        // Dijalankan ulang: pengajuan yang masih menunggu tidak digandakan.
        $this->seed(StockAndOutletRequestSeeder::class);
        $this->assertSame(5, StockRequest::count());
        $this->assertSame(2, OutletChangeRequest::count());
    }
}
