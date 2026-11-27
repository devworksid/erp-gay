<?php

namespace Tests\Unit;

use App\Enums\RequestStatus;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Services\OutletChangeRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OutletChangeRequestServiceTest extends TestCase
{
    use RefreshDatabase;

    private OutletChangeRequestService $service;

    private Outlet $outlet;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(OutletChangeRequestService::class);
        $this->sales = User::factory()->create(); // role sales
        $this->outlet = Outlet::factory()->create([
            'name' => 'Toko Makmur', 'owner_name' => 'Pak Budi', 'phone' => '081111111111', 'type' => 'toko',
            'address' => 'Jl. Majapahit 10', 'latitude' => -7.4722, 'longitude' => 112.4338, 'notes' => 'Catatan lama',
        ]);
    }

    /** @return array<string, string> */
    private function errors(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return array_map(fn ($m) => $m[0], $e->errors());
        }
        $this->fail('ValidationException tidak dilempar.');
    }

    public function test_submit_stores_only_changed_allowed_fields(): void
    {
        $request = $this->service->submit($this->outlet, [
            'name' => '  Toko Makmur  ',          // sama setelah trim -> bukan perubahan
            'owner_name' => 'Bu Sari',
            'type' => 'warung',
            'latitude' => '-7.4722000',            // sama -> bukan perubahan
            'longitude' => 112.4350,
            'notes' => 'Bukan field yang diizinkan',
            'area_id' => 99,
        ], 'Ganti pemilik.', $this->sales);

        $this->assertSame(RequestStatus::Pending, $request->status);
        $this->assertSame([
            'owner_name' => ['old' => 'Pak Budi', 'new' => 'Bu Sari'],
            'type' => ['old' => 'toko', 'new' => 'warung'],
            'longitude' => ['old' => '112.4338000', 'new' => '112.4350000'],
        ], $request->fresh()->changes);
        $this->assertTrue($request->changesLocation());
        // Outlet belum berubah.
        $this->assertSame('Pak Budi', $this->outlet->fresh()->owner_name);
    }

    public function test_empty_text_becomes_null(): void
    {
        $request = $this->service->submit($this->outlet, ['phone' => '  '], null, User::factory()->asm()->create());

        $this->assertSame(['phone' => ['old' => '081111111111', 'new' => null]], $request->changes);
        $this->assertNull($request->reason);
    }

    public function test_rejects_when_nothing_changed(): void
    {
        $this->assertSame('Tidak ada data yang berubah.', $this->errors(fn () => $this->service->submit($this->outlet, [
            'name' => 'Toko Makmur', 'notes' => 'beda tapi tidak diizinkan',
        ], null, $this->sales))['changes']);
    }

    public function test_rejects_second_pending_request_for_same_outlet(): void
    {
        $this->service->submit($this->outlet, ['owner_name' => 'Bu Sari'], null, $this->sales);

        $this->assertStringContainsString('menunggu approval', $this->errors(fn () => $this->service->submit($this->outlet, ['phone' => '082222222222'], null, $this->sales))['outlet_id']);

        OutletChangeRequest::query()->update(['status' => 'approved']);
        $this->service->submit($this->outlet, ['phone' => '082222222222'], null, $this->sales);
        $this->assertSame(2, OutletChangeRequest::count());
    }

    public function test_only_asm_or_sales_can_submit(): void
    {
        foreach ([User::factory()->master()->create(), User::factory()->logistik()->create()] as $user) {
            $this->assertArrayHasKey('submitted_by', $this->errors(fn () => $this->service->submit($this->outlet, ['owner_name' => 'X'], null, $user)));
        }
    }

    public function test_value_validation(): void
    {
        $errors = $this->errors(fn () => $this->service->submit($this->outlet, [
            'name' => ' ', 'type' => 'mall', 'latitude' => 95, 'longitude' => 'abc',
        ], null, $this->sales));

        $this->assertSame(['name', 'type', 'latitude', 'longitude'], array_keys($errors));
    }

    public function test_deleted_outlet_is_refused(): void
    {
        $this->outlet->delete();

        $this->assertSame('Outlet sudah dihapus.', $this->errors(fn () => $this->service->submit($this->outlet, ['owner_name' => 'X'], null, $this->sales))['outlet_id']);
    }
}
