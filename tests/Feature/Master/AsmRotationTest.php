<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Database\Factories\AsmAreaRotationFactory as F;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AsmRotationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private User $asm;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create(['username' => 'master']);
        $this->asm = User::factory()->asm()->create(['name' => 'Suwanto', 'username' => 'asm.suwanto']);
        $this->area = Area::factory()->create(['name' => 'Mojosari']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => F::day(0),
            'end_date' => '',
            'notes' => 'Rotasi awal tahun',
        ];
    }

    private function rotation(array $attributes = [], string $state = 'running'): AsmAreaRotation
    {
        return AsmAreaRotation::factory()->{$state}()->create($attributes + [
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
        ]);
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonMasterRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('nonMasterRoles')]
    public function test_non_master_roles_get_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $rotation = $this->rotation();

        $this->actingAs($user)->get('/master/asm-rotations')->assertForbidden();
        $this->actingAs($user)->get('/master/asm-rotations/create')->assertForbidden();
        $this->actingAs($user)->post('/master/asm-rotations', $this->payload())->assertForbidden();
        $this->actingAs($user)->get("/master/asm-rotations/{$rotation->id}/edit")->assertForbidden();
        $this->actingAs($user)->put("/master/asm-rotations/{$rotation->id}", $this->payload())->assertForbidden();
        $this->actingAs($user)->patch("/master/asm-rotations/{$rotation->id}/end")->assertForbidden();
        $this->actingAs($user)->delete("/master/asm-rotations/{$rotation->id}")->assertForbidden();

        $this->assertNull($rotation->fresh()->end_date);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/master/asm-rotations')->assertRedirect(route('login'));
    }

    public function test_sidebar_has_rotation_menu(): void
    {
        $this->actingAs($this->master)->get('/master/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Pengguna &amp; Wilayah', 'Penugasan', 'Rotasi Area ASM'], false)
            ->assertSee('href="'.route('master.asm-rotations.index').'"', false);
    }

    // ---------------------------------------------------------------------
    // Tambah
    // ---------------------------------------------------------------------

    public function test_master_can_create_rotation(): void
    {
        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.asm-rotations.index'))
            ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil disimpan.');

        $rotation = AsmAreaRotation::firstOrFail();
        $this->assertSame($this->asm->id, $rotation->asm_id);
        $this->assertSame($this->area->id, $rotation->area_id);
        $this->assertSame(F::day(0), $rotation->start_date->toDateString());
        $this->assertNull($rotation->end_date);
        $this->assertSame('Rotasi awal tahun', $rotation->notes);
        $this->assertSame($this->master->id, $rotation->created_by);
        $this->assertSame(AsmAreaRotation::STATUS_RUNNING, $rotation->status);
    }

    public function test_overlapping_rotation_in_same_area_is_rejected(): void
    {
        $other = User::factory()->asm()->create(['name' => 'Budi']);
        $this->rotation(['start_date' => F::day(-10), 'end_date' => F::day(20)]);

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $other->id, 'start_date' => F::day(5)]))
            ->assertRedirect('/master/asm-rotations/create')
            ->assertSessionHasErrors([
                'area_id' => 'Area Mojosari masih dipegang Suwanto sampai '.AsmAreaRotation::formatDate(\Carbon\Carbon::parse(F::day(20))).'.',
            ]);

        $this->assertSame(1, AsmAreaRotation::count());

        // Tanpa tanggal selesai: "sampai sekarang".
        AsmAreaRotation::query()->delete();
        $this->rotation(['start_date' => F::day(-10), 'end_date' => null]);
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $other->id, 'start_date' => F::day(5)]))
            ->assertSessionHasErrors(['area_id' => 'Area Mojosari masih dipegang Suwanto sampai sekarang.']);
    }

    public function test_non_overlapping_rotation_in_same_area_is_allowed(): void
    {
        $other = User::factory()->asm()->create();
        $this->rotation(['start_date' => F::day(-60), 'end_date' => F::day(-1)]);

        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $other->id, 'start_date' => F::day(0)]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, AsmAreaRotation::count());
    }

    public function test_end_previous_option_ends_old_rotation_one_day_before(): void
    {
        $other = User::factory()->asm()->create(['name' => 'Budi']);
        $old = $this->rotation(['start_date' => F::day(-30), 'end_date' => null]);

        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload([
                'asm_id' => $other->id, 'start_date' => F::day(7), 'end_previous' => '1',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rotasi Budi di area Mojosari berhasil disimpan.');

        $old->refresh();
        $this->assertSame(F::day(6), $old->end_date->toDateString());
        $this->assertSame($this->master->id, $old->ended_by);
        $this->assertSame(2, AsmAreaRotation::count());
    }

    public function test_end_previous_cannot_cut_rotation_that_starts_later(): void
    {
        $other = User::factory()->asm()->create();
        // Rotasi terjadwal yang mulai setelah tanggal mulai baru tidak bisa "dipotong".
        $this->rotation(['start_date' => F::day(10), 'end_date' => F::day(40)], 'scheduled');

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $other->id, 'start_date' => F::day(5), 'end_previous' => '1']))
            ->assertSessionHasErrors('area_id');

        $this->assertSame(1, AsmAreaRotation::count());
    }

    public function test_one_asm_can_hold_two_areas(): void
    {
        $second = Area::factory()->create(['name' => 'Sooko']);

        $this->actingAs($this->master)->post('/master/asm-rotations', $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->master)->post('/master/asm-rotations', $this->payload(['area_id' => $second->id]))->assertSessionHasNoErrors();

        $this->assertSame(['Mojosari', 'Sooko'], $this->asm->activeAreas()->orderBy('areas.name')->pluck('areas.name')->all());
        $this->assertSame('Suwanto', $second->currentAsm?->name);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidAsmStates(): array
    {
        return ['nonaktif' => ['inactive'], 'pending' => ['pending'], 'terhapus' => ['deleted'], 'bukan asm' => ['logistik']];
    }

    #[DataProvider('invalidAsmStates')]
    public function test_invalid_asm_cannot_be_selected(string $state): void
    {
        $asm = match ($state) {
            'inactive' => User::factory()->asm()->inactive()->create(),
            'pending' => User::factory()->asm()->pending()->create(),
            'deleted' => tap(User::factory()->asm()->create())->delete(),
            'logistik' => User::factory()->logistik()->create(),
        };

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $asm->id]))
            ->assertSessionHasErrors(['asm_id' => 'ASM harus akun ASM yang aktif dan sudah disetujui.']);

        $this->assertSame(0, AsmAreaRotation::count());
        $this->actingAs($this->master)->get('/master/asm-rotations/create')
            ->assertDontSee('<option value="'.$asm->id.'"', false);
    }

    public function test_inactive_area_cannot_be_selected(): void
    {
        $inactive = Area::factory()->create(['name' => 'Area Tutup', 'is_active' => false]);

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['area_id' => $inactive->id]))
            ->assertSessionHasErrors(['area_id' => 'Area harus area yang aktif.']);

        $this->actingAs($this->master)->get('/master/asm-rotations/create')
            ->assertDontSee('Area Tutup');
    }

    public function test_validation_messages_are_in_indonesian(): void
    {
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', [
                'asm_id' => '', 'area_id' => '', 'start_date' => '', 'end_date' => 'bukan-tanggal', 'notes' => str_repeat('a', 501),
            ])
            ->assertSessionHasErrors([
                'asm_id' => 'Pilih ASM.',
                'area_id' => 'Pilih area.',
                'start_date' => 'Tanggal mulai wajib diisi.',
                'end_date' => 'Format tanggal selesai tidak valid.',
                'notes' => 'Catatan maksimal 500 karakter.',
            ]);

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(5), 'end_date' => F::day(1)]))
            ->assertSessionHasErrors(['end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
    }

    public function test_create_form_prefills_area_and_sends_holder_data(): void
    {
        $holder = User::factory()->asm()->create(['name' => 'Budi']);
        $this->rotation(['asm_id' => $holder->id, 'start_date' => F::day(-30)]);

        $response = $this->actingAs($this->master)->get('/master/asm-rotations/create?area_id='.$this->area->id);

        $response->assertOk()
            ->assertSeeInOrder(['PENUGASAN', 'Tambah Rotasi', 'Kembali ke daftar', 'Data rotasi'])
            ->assertSee('<option value="'.$this->area->id.'" selected>', false)
            ->assertSee('Akhiri rotasi ASM sebelumnya sehari sebelum tanggal mulai')
            ->assertSee('Kosongkan jika belum ditentukan.');

        $response->assertViewHas('areaHolders', fn ($h) => $h[$this->area->id]['asm'] === 'Budi');
        $response->assertViewHas('asmAreas', fn ($a) => $a[$holder->id] === ['Mojosari'] && $a[$this->asm->id] === []);
    }

    // ---------------------------------------------------------------------
    // Ubah
    // ---------------------------------------------------------------------

    public function test_scheduled_rotation_can_change_all_fields(): void
    {
        $rotation = $this->rotation([], 'scheduled');
        $otherAsm = User::factory()->asm()->create(['name' => 'Budi']);
        $otherArea = Area::factory()->create(['name' => 'Sooko']);

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", [
                'asm_id' => $otherAsm->id, 'area_id' => $otherArea->id,
                'start_date' => F::day(20), 'end_date' => F::day(50), 'notes' => 'Diundur',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rotasi Budi di area Sooko berhasil disimpan.');

        $rotation->refresh();
        $this->assertSame([$otherAsm->id, $otherArea->id, F::day(20), F::day(50), 'Diundur'], [
            $rotation->asm_id, $rotation->area_id, $rotation->start_date->toDateString(), $rotation->end_date->toDateString(), $rotation->notes,
        ]);
    }

    public function test_update_rejects_overlap_but_ignores_itself(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(10), 'end_date' => F::day(40)], 'scheduled');
        $this->rotation(['asm_id' => User::factory()->asm()->create(['name' => 'Budi'])->id, 'start_date' => F::day(50), 'end_date' => null], 'scheduled');

        // Mengubah catatan saja (periode beririsan dengan dirinya sendiri) boleh.
        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(10), 'end_date' => F::day(40), 'notes' => 'Ok']))
            ->assertSessionHasNoErrors();

        // Memperpanjang sampai beririsan dengan rotasi Budi ditolak.
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(10), 'end_date' => F::day(60)]))
            ->assertSessionHasErrors(['area_id' => 'Area Mojosari masih dipegang Budi sampai sekarang.']);

        $this->assertSame(F::day(40), $rotation->fresh()->end_date->toDateString());
    }

    public function test_running_rotation_can_only_change_end_date_and_notes(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-30), 'end_date' => null]);
        $otherAsm = User::factory()->asm()->create();
        $otherArea = Area::factory()->create();

        $this->actingAs($this->master)->get("/master/asm-rotations/{$rotation->id}/edit")
            ->assertOk()
            ->assertSee('Rotasi sedang berjalan: hanya tanggal selesai dan catatan yang bisa diubah.')
            ->assertDontSee('name="asm_id"', false)
            ->assertDontSee('name="area_id"', false)
            ->assertDontSee('name="start_date"', false)
            ->assertSee('name="end_date"', false)
            ->assertSee('name="notes"', false);

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", [
                'asm_id' => $otherAsm->id, 'area_id' => $otherArea->id, 'start_date' => F::day(-5),
                'end_date' => F::day(30), 'notes' => 'Diperpanjang',
            ])
            ->assertSessionHasNoErrors();

        $rotation->refresh();
        $this->assertSame($this->asm->id, $rotation->asm_id);
        $this->assertSame($this->area->id, $rotation->area_id);
        $this->assertSame(F::day(-30), $rotation->start_date->toDateString());
        $this->assertSame(F::day(30), $rotation->end_date->toDateString());
        $this->assertSame('Diperpanjang', $rotation->notes);

        // Tanggal selesai sebelum tanggal mulai ditolak.
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", ['end_date' => F::day(-40)])
            ->assertSessionHasErrors('end_date');
    }

    public function test_finished_rotation_cannot_be_edited_or_deleted(): void
    {
        $rotation = $this->rotation([], 'finished');
        $end = $rotation->end_date->toDateString();

        $this->actingAs($this->master)->get("/master/asm-rotations/{$rotation->id}/edit")
            ->assertRedirect(route('master.asm-rotations.index'))
            ->assertSessionHas('error', 'Rotasi yang sudah selesai tidak bisa diubah.');

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['end_date' => F::day(5)]))
            ->assertRedirect(route('master.asm-rotations.index'))
            ->assertSessionHas('error', 'Rotasi yang sudah selesai tidak bisa diubah.');

        $this->actingAs($this->master)->from('/master/asm-rotations?status=selesai')
            ->delete("/master/asm-rotations/{$rotation->id}")
            ->assertSessionHas('error', 'Hanya rotasi terjadwal yang bisa dihapus.');

        $this->actingAs($this->master)->from('/master/asm-rotations?status=selesai')
            ->patch("/master/asm-rotations/{$rotation->id}/end")
            ->assertSessionHas('error', 'Hanya rotasi yang sedang berjalan yang bisa diakhiri.');

        $this->assertModelExists($rotation);
        $this->assertSame($end, $rotation->fresh()->end_date->toDateString());
    }

    // ---------------------------------------------------------------------
    // Hapus & akhiri
    // ---------------------------------------------------------------------

    public function test_scheduled_rotation_can_be_deleted_but_running_cannot(): void
    {
        $scheduled = $this->rotation([], 'scheduled');

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->delete("/master/asm-rotations/{$scheduled->id}")
            ->assertRedirect('/master/asm-rotations')
            ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil dihapus.');

        $this->assertModelMissing($scheduled);

        $running = $this->rotation();
        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->delete("/master/asm-rotations/{$running->id}")
            ->assertSessionHas('error', 'Hanya rotasi terjadwal yang bisa dihapus.');
        $this->assertModelExists($running);
    }

    public function test_running_rotation_can_be_ended(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-30), 'end_date' => null]);

        // Default: hari ini.
        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end")
            ->assertRedirect('/master/asm-rotations')
            ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil diakhiri.');

        $rotation->refresh();
        $this->assertSame(F::day(0), $rotation->end_date->toDateString());
        $this->assertSame($this->master->id, $rotation->ended_by);
        // Berakhir hari ini = masih berjalan sampai akhir hari ini.
        $this->assertSame(AsmAreaRotation::STATUS_RUNNING, $rotation->status);
    }

    public function test_end_date_must_be_between_start_and_today(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-10), 'end_date' => null]);

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => F::day(1)])
            ->assertSessionHas('error', 'Tanggal selesai tidak boleh setelah hari ini.');

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => F::day(-11)])
            ->assertSessionHas('error', 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.AsmAreaRotation::formatDate($rotation->start_date).').');

        $this->assertNull($rotation->fresh()->end_date);

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => F::day(-3)])
            ->assertSessionHas('success');

        $this->assertSame(F::day(-3), $rotation->fresh()->end_date->toDateString());
        $this->assertSame(AsmAreaRotation::STATUS_FINISHED, $rotation->fresh()->status);
    }

    // ---------------------------------------------------------------------
    // Status, durasi, scope
    // ---------------------------------------------------------------------

    public function test_status_is_computed_from_dates(): void
    {
        $make = fn (?int $start, ?int $end) => new AsmAreaRotation([
            'start_date' => F::day($start), 'end_date' => $end === null ? null : F::day($end),
        ]);

        $this->assertSame('terjadwal', $make(1, null)->status);
        $this->assertSame('Terjadwal', $make(1, 5)->status_label);
        $this->assertSame('berjalan', $make(0, null)->status);
        $this->assertSame('berjalan', $make(-5, 0)->status);
        $this->assertSame('berjalan', $make(-5, 5)->status);
        $this->assertSame('selesai', $make(-5, -1)->status);
        $this->assertSame('Selesai', $make(-5, -1)->status_label);

        // Scope sejalan dengan accessor.
        $running = $this->rotation(['start_date' => F::day(-5), 'end_date' => F::day(0)]);
        $scheduled = $this->rotation(['area_id' => Area::factory()->create()->id], 'scheduled');
        $finished = $this->rotation(['area_id' => Area::factory()->create()->id], 'finished');

        $this->assertSame([$running->id], AsmAreaRotation::running()->pluck('id')->all());
        $this->assertSame([$scheduled->id], AsmAreaRotation::scheduled()->pluck('id')->all());
        $this->assertSame([$finished->id], AsmAreaRotation::finished()->pluck('id')->all());
    }

    public function test_duration_and_period_labels(): void
    {
        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => '2027-01-31']);
        $this->assertSame('3 bulan', $r->duration_label);
        $this->assertSame('1 Nov 2026 – 31 Jan 2027', $r->period_label);

        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => '2027-02-12']);
        $this->assertSame('3 bulan 12 hari', $r->duration_label);

        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => '2026-11-01']);
        $this->assertSame('1 hari', $r->duration_label);

        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => null]);
        $this->assertSame('Sejak 1 Nov 2026', $r->duration_label);
        $this->assertSame('1 Nov 2026 – sekarang', $r->period_label);
    }

    // ---------------------------------------------------------------------
    // Halaman daftar
    // ---------------------------------------------------------------------

    public function test_index_shows_stats_alert_and_hides_finished_by_default(): void
    {
        $sooko = Area::factory()->create(['name' => 'Sooko']);
        Area::factory()->create(['name' => 'Area Tutup', 'is_active' => false]);
        $budi = User::factory()->asm()->create(['name' => 'Budi Santoso']);

        $this->rotation(['notes' => 'Catatan panjang untuk rotasi berjalan']);                // Mojosari, berjalan
        $this->rotation(['asm_id' => $budi->id, 'area_id' => $sooko->id], 'scheduled');       // Sooko, terjadwal
        $this->rotation(['area_id' => $sooko->id, 'start_date' => F::day(-90), 'end_date' => F::day(-60)]); // selesai

        $response = $this->actingAs($this->master)->get('/master/asm-rotations');

        $response->assertOk()
            ->assertSeeInOrder(['PENUGASAN', 'Rotasi Area ASM', 'Atur area kerja tiap Area Sales Manager per periode.', 'Tambah Rotasi'])
            ->assertViewHas('stats', ['covered' => 1, 'areas' => 2, 'uncovered' => 1, 'scheduled' => 1])
            ->assertSeeInOrder(['Area tercover', '1', 'dari 2', 'Punya ASM hari ini', 'Area tanpa ASM', '1', 'Perlu ditugaskan', 'Rotasi terjadwal', '1', 'Mulai dalam waktu dekat'])
            ->assertSee('1 area belum punya ASM: Sooko.')
            ->assertSee('href="'.e(route('master.asm-rotations.create', ['area_id' => $sooko->id])).'"', false)
            // Berjalan dulu, lalu terjadwal; selesai disembunyikan.
            ->assertSeeInOrder(['Mojosari', 'Berjalan', 'Sooko', 'Terjadwal'])
            ->assertSee('Menampilkan 2 dari 3 rotasi')
            ->assertSee('title="Catatan panjang untuk rotasi berjalan"', false)
            ->assertSee('Akhiri')
            ->assertSee('Hapus');

        $this->actingAs($this->master)->get('/master/asm-rotations?status=selesai')
            ->assertSee('Selesai')->assertSee('Menampilkan 1 dari 3 rotasi');

        $this->actingAs($this->master)->get('/master/asm-rotations?status=semua')
            ->assertSeeInOrder(['Berjalan', 'Terjadwal', 'Selesai'])
            ->assertSee('Menampilkan 3 dari 3 rotasi');

        $this->actingAs($this->master)->get('/master/asm-rotations?q=budi')
            ->assertSee('Budi Santoso')->assertSee('Menampilkan 1 dari 3 rotasi');

        $this->actingAs($this->master)->get('/master/asm-rotations?area='.$this->area->id)
            ->assertSee('Menampilkan 1 dari 3 rotasi');
    }

    public function test_area_with_deactivated_asm_counts_as_uncovered(): void
    {
        $this->rotation();
        $this->asm->update(['is_active' => false]);

        $this->actingAs($this->master)->get('/master/asm-rotations')
            ->assertViewHas('stats', fn ($s) => $s['covered'] === 0 && $s['uncovered'] === 1)
            ->assertSee('1 area belum punya ASM: Mojosari.');
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->master)->get('/master/asm-rotations')
            ->assertOk()
            ->assertSee('Belum ada rotasi area.');
    }

    // ---------------------------------------------------------------------
    // Integrasi halaman Pengguna
    // ---------------------------------------------------------------------

    public function test_user_detail_shows_active_rotation_areas(): void
    {
        $sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->rotation();
        $this->rotation(['area_id' => $sooko->id]);
        $this->rotation(['area_id' => Area::factory()->create(['name' => 'Lama'])->id], 'finished');

        $this->actingAs($this->master)->get("/master/users/{$this->asm->id}")
            ->assertOk()
            ->assertSeeInOrder(['Data kepegawaian', 'Area aktif (rotasi)', 'Mojosari, Sooko'])
            ->assertDontSee('Lama');

        $idle = User::factory()->asm()->create();
        $this->actingAs($this->master)->get("/master/users/{$idle->id}")
            ->assertSeeInOrder(['Area aktif (rotasi)', '-']);
    }
}
