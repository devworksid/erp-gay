<?php

namespace Tests\Unit;

use App\Enums\OutletOrderStatus;
use App\Models\Outlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Outlet::recordOrder() & OutletOrderStatus: logika status order (disiapkan untuk modul order).
 */
class OutletRecordOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_follows_order_count(): void
    {
        $this->assertSame(OutletOrderStatus::BelumOrder, OutletOrderStatus::fromOrderCount(0));
        $this->assertSame(OutletOrderStatus::Noo, OutletOrderStatus::fromOrderCount(1));
        $this->assertSame(OutletOrderStatus::Roo, OutletOrderStatus::fromOrderCount(2));
        $this->assertSame(OutletOrderStatus::Roo, OutletOrderStatus::fromOrderCount(15));
    }

    public function test_record_order_changes_status_belum_order_to_noo_to_roo_and_fills_dates(): void
    {
        $outlet = Outlet::factory()->create();
        $this->assertSame(OutletOrderStatus::BelumOrder, $outlet->order_status);
        $this->assertFalse($outlet->is_effective_call);
        $this->assertNull($outlet->first_order_at);

        $first = Carbon::parse('2026-11-01 09:30:00');
        $outlet->recordOrder($first);
        $outlet->refresh();

        $this->assertSame(1, $outlet->order_count);
        $this->assertSame(OutletOrderStatus::Noo, $outlet->order_status);
        $this->assertTrue($outlet->is_effective_call);
        $this->assertTrue($outlet->first_order_at->equalTo($first));
        $this->assertTrue($outlet->last_order_at->equalTo($first));

        $second = Carbon::parse('2026-11-10 14:00:00');
        $outlet->recordOrder($second);
        $outlet->refresh();

        $this->assertSame(2, $outlet->order_count);
        $this->assertSame(OutletOrderStatus::Roo, $outlet->order_status);
        $this->assertTrue($outlet->first_order_at->equalTo($first), 'Order pertama tidak berubah.');
        $this->assertTrue($outlet->last_order_at->equalTo($second));

        $outlet->recordOrder(new \DateTimeImmutable('2026-11-12 08:00:00'));
        $outlet->refresh();

        $this->assertSame(3, $outlet->order_count);
        $this->assertSame(OutletOrderStatus::Roo, $outlet->order_status);
        $this->assertSame('2026-11-12 08:00:00', $outlet->last_order_at->format('Y-m-d H:i:s'));
    }

    public function test_effective_call_scope_counts_noo_and_roo(): void
    {
        Outlet::factory()->create();
        Outlet::factory()->noo()->create();
        Outlet::factory()->count(2)->roo()->create();

        $this->assertSame(1, Outlet::notOrdered()->count());
        $this->assertSame(1, Outlet::noo()->count());
        $this->assertSame(2, Outlet::roo()->count());
        $this->assertSame(Outlet::noo()->count() + Outlet::roo()->count(), Outlet::effectiveCall()->count());
    }
}
