<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\SalesAreaRotation;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Smoke test halaman Rotasi Area Sales (ASM): index, tambah, dan ubah harus selalu terbuka
 * (200) dalam tiga kondisi data ASM: tanpa area, area tanpa sales/rotasi, dan lengkap.
 */
class SalesRotationPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function asmWithArea(): User
    {
        $asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create([
            'asm_id' => $asm->id,
            'area_id' => Area::factory()->create(['name' => 'Kota Mojokerto'])->id,
            'start_date' => '2026-11-01',
        ]);

        return $asm;
    }

    public function test_index_for_asm_without_area_shows_alert_and_disabled_button(): void
    {
        $asm = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($asm)
            ->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun. Hubungi Master.')
            ->assertSee('aria-describedby="no-area-info"', false)
            ->assertDontSee(route('asm.sales-rotations.create'), false);
    }

    public function test_index_for_asm_with_area_but_no_sales_shows_empty_state(): void
    {
        $asm = $this->asmWithArea();

        $this->actingAs($asm)
            ->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertSee('Belum ada rotasi area sales.')
            ->assertSee(route('asm.sales-rotations.create'), false);
    }

    public function test_index_with_sales_and_rotations_in_every_status(): void
    {
        $asm = $this->asmWithArea();
        $area = $asm->activeAreas()->first();
        $andi = User::factory()->create(['name' => 'Andi', 'asm_id' => $asm->id]);
        User::factory()->create(['name' => 'Budi', 'asm_id' => $asm->id]);

        $running = SalesAreaRotation::factory()->create(['sales_id' => $andi->id, 'area_id' => $area->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']);
        $scheduled = SalesAreaRotation::factory()->create(['sales_id' => $andi->id, 'area_id' => $area->id, 'start_date' => '2026-12-01', 'end_date' => null]);
        SalesAreaRotation::factory()->create(['sales_id' => $andi->id, 'area_id' => $area->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31']);

        $this->actingAs($asm)
            ->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertSee('Andi')
            ->assertSee('Budi')
            ->assertSee('Akhiri rotasi Andi di Kota Mojokerto')
            ->assertSee('Hapus rotasi Andi di Kota Mojokerto')
            ->assertSee(route('asm.sales-rotations.edit', $running), false);

        $this->actingAs($asm)->get(route('asm.sales-rotations.index', ['status' => 'semua']))->assertOk();
        $this->actingAs($asm)->get(route('asm.sales-rotations.create'))->assertOk();
        $this->actingAs($asm)->get(route('asm.sales-rotations.create', ['sales_id' => $andi->id]))->assertOk();
        $this->actingAs($asm)->get(route('asm.sales-rotations.edit', $running))->assertOk();
        $this->actingAs($asm)->get(route('asm.sales-rotations.edit', $scheduled))->assertOk();
    }
}
