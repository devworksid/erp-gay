<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\SalesAreaRotation;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rotasi Area Sales (ASM): kepemilikan sales & area, bentrok per sales, akhiri rotasi
 * sebelumnya, currentArea(), dan akses.
 */
class SalesRotationTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private Area $kota;

    private Area $sooko;

    private Area $lain;

    private User $andi;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->lain = Area::factory()->create(['name' => 'Area Lain']);

        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        foreach ([$this->kota, $this->sooko] as $area) {
            AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $area->id, 'start_date' => '2026-11-01']);
        }

        $this->andi = User::factory()->create(['name' => 'Andi', 'asm_id' => $this->asm->id]);
        $this->budi = User::factory()->create(['name' => 'Budi', 'asm_id' => $this->asm->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return $override + [
            'sales_id' => $this->andi->id,
            'area_id' => $this->kota->id,
            'start_date' => '2026-11-20',
            'end_date' => '',
            'notes' => 'Penugasan awal',
        ];
    }

    private function rotation(array $attributes = []): SalesAreaRotation
    {
        return SalesAreaRotation::factory()->create($attributes + [
            'sales_id' => $this->andi->id,
            'area_id' => $this->kota->id,
            'start_date' => '2026-11-01',
            'end_date' => null,
        ]);
    }

    public function test_asm_can_create_rotation_for_own_sales_in_own_area(): void
    {
        $this->actingAs($this->asm)->get(route('asm.sales-rotations.create'))->assertOk()
            ->assertSee('Data rotasi')
            ->assertSee('Kota Mojokerto')
            ->assertDontSee('Area Lain');

        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload())
            ->assertRedirect(route('asm.sales-rotations.index'))
            ->assertSessionHas('success', 'Rotasi Andi di area Kota Mojokerto berhasil disimpan.');

        $this->assertDatabaseHas('sales_area_rotations', [
            'sales_id' => $this->andi->id,
            'area_id' => $this->kota->id,
            'end_date' => null,
            'notes' => 'Penugasan awal',
            'created_by' => $this->asm->id,
        ]);
    }

    public function test_area_or_sales_outside_asm_is_rejected(): void
    {
        $otherAsm = User::factory()->asm()->create();
        $foreign = User::factory()->create(['asm_id' => $otherAsm->id]);
        $pending = User::factory()->pending()->create(['asm_id' => $this->asm->id]);

        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload(['area_id' => $this->lain->id]))
            ->assertSessionHasErrors(['area_id' => 'Area harus salah satu area Anda.']);

        foreach ([$foreign, $pending, $this->asm] as $user) {
            $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload(['sales_id' => $user->id]))
                ->assertSessionHasErrors(['sales_id' => 'Sales harus sales milik Anda yang aktif dan sudah disetujui.']);
        }

        $this->assertDatabaseCount('sales_area_rotations', 0);
    }

    public function test_same_sales_cannot_have_overlapping_rotations(): void
    {
        $this->rotation(['end_date' => '2026-12-31']);

        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload([
            'area_id' => $this->sooko->id, 'start_date' => '2026-12-01',
        ]))->assertSessionHasErrors(['sales_id' => 'Andi masih bertugas di Kota Mojokerto sampai 31 Des 2026.']);

        $this->assertDatabaseCount('sales_area_rotations', 1);

        // Periode tidak beririsan boleh.
        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload([
            'area_id' => $this->sooko->id, 'start_date' => '2027-01-01',
        ]))->assertSessionHasNoErrors();
    }

    public function test_end_previous_option_ends_old_rotation_one_day_before(): void
    {
        $old = $this->rotation();

        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload([
            'area_id' => $this->sooko->id, 'start_date' => '2026-12-01',
        ]))->assertSessionHasErrors(['sales_id' => 'Andi masih bertugas di Kota Mojokerto sampai sekarang.']);

        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload([
            'area_id' => $this->sooko->id, 'start_date' => '2026-12-01', 'end_previous' => '1',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('asm.sales-rotations.index'));

        $old->refresh();
        $this->assertSame('2026-11-30', $old->end_date->toDateString());
        $this->assertSame($this->asm->id, $old->ended_by);
        $this->assertDatabaseHas('sales_area_rotations', ['sales_id' => $this->andi->id, 'area_id' => $this->sooko->id]);
    }

    public function test_two_sales_can_share_area_in_same_period(): void
    {
        $this->rotation();

        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), $this->payload([
            'sales_id' => $this->budi->id, 'start_date' => '2026-11-01',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, SalesAreaRotation::query()->running()->where('area_id', $this->kota->id)->count());
    }

    public function test_current_area_uses_running_rotation_then_falls_back_to_area_id(): void
    {
        $this->andi->update(['area_id' => $this->lain->id]);
        $this->assertSame($this->lain->id, $this->andi->fresh()->currentArea()?->id);

        $this->rotation(['area_id' => $this->kota->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31']); // selesai
        $this->rotation(['area_id' => $this->sooko->id, 'start_date' => '2026-12-01', 'end_date' => null]);      // terjadwal
        $this->assertSame($this->lain->id, $this->andi->fresh()->currentArea()?->id);

        $this->rotation(['area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']); // berjalan
        $this->assertSame($this->kota->id, $this->andi->fresh()->currentArea()?->id);
    }

    public function test_status_rules_for_update_end_and_delete(): void
    {
        $running = $this->rotation();
        $scheduled = $this->rotation(['sales_id' => $this->budi->id, 'start_date' => '2026-12-01']);
        $finished = $this->rotation(['start_date' => '2026-09-01', 'end_date' => '2026-10-31']);

        // Berjalan: hanya tanggal selesai & catatan; area tetap.
        $this->actingAs($this->asm)->put(route('asm.sales-rotations.update', $running), [
            'area_id' => $this->sooko->id, 'end_date' => '2026-12-31', 'notes' => 'Diperpanjang',
        ])->assertSessionHasNoErrors();
        $running->refresh();
        $this->assertSame($this->kota->id, $running->area_id);
        $this->assertSame('2026-12-31', $running->end_date->toDateString());

        // Berjalan tidak bisa dihapus, bisa diakhiri.
        $this->actingAs($this->asm)->delete(route('asm.sales-rotations.destroy', $running))->assertSessionHas('error');
        $this->actingAs($this->asm)->patch(route('asm.sales-rotations.end', $running), ['end_date' => '2026-11-20'])
            ->assertSessionHas('success');
        $this->assertSame('2026-11-20', $running->fresh()->end_date->toDateString());

        // Terjadwal bisa dihapus.
        $this->actingAs($this->asm)->delete(route('asm.sales-rotations.destroy', $scheduled))->assertSessionHas('success');
        $this->assertModelMissing($scheduled);

        // Selesai read-only.
        $this->actingAs($this->asm)->get(route('asm.sales-rotations.edit', $finished))
            ->assertRedirect(route('asm.sales-rotations.index'));
    }

    public function test_index_shows_stats_and_unassigned_alert(): void
    {
        $this->rotation();

        $this->actingAs($this->asm)->get(route('asm.sales-rotations.index'))->assertOk()
            ->assertSee('Rotasi Area Sales')
            ->assertSee('1 sales belum punya area: Budi.')
            ->assertSee(route('asm.sales-rotations.create', ['sales_id' => $this->budi->id]), false)
            ->assertSee('dari 2 sales');
    }

    public function test_asm_without_area_sees_disabled_button(): void
    {
        $empty = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($empty)->get(route('asm.sales-rotations.index'))->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun. Hubungi Master.');
        $this->actingAs($empty)->get(route('asm.sales-rotations.create'))
            ->assertRedirect(route('asm.sales-rotations.index'));
    }

    public function test_other_asm_gets_404(): void
    {
        $rotation = $this->rotation();
        $otherAsm = User::factory()->asm()->create();

        $this->actingAs($otherAsm)->get(route('asm.sales-rotations.edit', $rotation))->assertNotFound();
        $this->actingAs($otherAsm)->put(route('asm.sales-rotations.update', $rotation), ['end_date' => ''])->assertNotFound();
        $this->actingAs($otherAsm)->patch(route('asm.sales-rotations.end', $rotation))->assertNotFound();
        $this->actingAs($otherAsm)->delete(route('asm.sales-rotations.destroy', $rotation))->assertNotFound();
        $this->actingAs($otherAsm)->get(route('asm.sales-rotations.index'))->assertOk()->assertDontSee('Andi');
    }

    /** @return array<string, array{string}> */
    public static function nonAsmRoles(): array
    {
        return ['master' => ['master'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('nonAsmRoles')]
    public function test_other_roles_get_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('asm.sales-rotations.index'))->assertForbidden();
        $this->actingAs($user)->post(route('asm.sales-rotations.store'), $this->payload())->assertForbidden();
    }

    public function test_sidebar_has_rotation_menu(): void
    {
        $this->actingAs($this->asm)->get(route('asm.dashboard'))->assertOk()
            ->assertSee('Rotasi Area Sales')
            ->assertSee(route('asm.sales-rotations.index'), false);
    }
}
