<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tampilan halaman Area (daftar, tambah, ubah) dengan gaya halaman Pengguna.
 */
class AreaPageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create(['username' => 'master']);
    }

    public function test_index_shows_header_stats_and_current_asm(): void
    {
        $mojosari = Area::factory()->create(['name' => 'Mojosari', 'description' => 'Wilayah selatan kabupaten']);
        Area::factory()->create(['name' => 'Sooko']);
        Area::factory()->create(['name' => 'Trowulan', 'is_active' => false]);
        $asm = User::factory()->asm()->create(['name' => 'Suwanto']);
        AsmAreaRotation::factory()->running()->create(['asm_id' => $asm->id, 'area_id' => $mojosari->id]);
        User::factory()->count(2)->create(['area_id' => $mojosari->id]);

        $response = $this->actingAs($this->master)->get('/master/areas');

        $response->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Area', 'Kelola wilayah kerja yang dipakai untuk rotasi ASM, pengguna, dan outlet.', 'Tambah Area'])
            ->assertViewHas('stats', ['total' => 3, 'active' => 2, 'uncovered' => 1])
            ->assertSeeInOrder([
                'Total area', '3', 'Semua area',
                'Area aktif', '2', 'Bisa dipilih di form',
                'Area tanpa ASM', '1', 'Belum ada rotasi berjalan hari ini',
            ])
            ->assertSeeInOrder(['No', 'Nama area', 'ASM saat ini', 'Jumlah pengguna', 'Status', 'Aksi'])
            ->assertSeeInOrder(['Mojosari', 'Wilayah selatan kabupaten', 'Suwanto', '2', 'Aktif'])
            ->assertSeeInOrder(['Sooko', 'Belum ada', 'Aktif'])
            ->assertSeeInOrder(['Trowulan', 'Nonaktif'])
            ->assertSee('Menampilkan 3 dari 3 area')
            // Teks berwarna, tanpa badge.
            ->assertSee('font-bold text-emerald-700 dark:text-emerald-400', false)
            ->assertSee('font-bold text-red-700 dark:text-red-400', false)
            ->assertSee('text-amber-700 dark:text-amber-400', false)
            ->assertDontSee('rounded px-2 py-0.5', false);

        // Data dialog: area yang masih dipegang ASM membawa nama ASM untuk peringatan.
        // (Js::from menulis tanda kutip sebagai ".)
        $this->assertMatchesRegularExpression('/Mojosari.{0,300}?asm\\\\u0022:\\\\u0022Suwanto/s', $response->getContent());
        $response->assertSee('Area nonaktif tidak bisa dipilih untuk rotasi baru.');
    }

    public function test_stat_uncovered_is_slate_when_all_active_areas_have_asm(): void
    {
        $area = Area::factory()->create();
        AsmAreaRotation::factory()->running()->create(['area_id' => $area->id]);

        $this->actingAs($this->master)->get('/master/areas')
            ->assertViewHas('stats', fn ($s) => $s['uncovered'] === 0)
            ->assertSee('mt-1 text-3xl font-bold tabular-nums text-slate-700 dark:text-slate-300', false);
    }

    public function test_finished_or_deactivated_asm_does_not_cover_area(): void
    {
        $finished = Area::factory()->create(['name' => 'Selesai']);
        $inactive = Area::factory()->create(['name' => 'Asm Nonaktif']);
        AsmAreaRotation::factory()->finished()->create(['area_id' => $finished->id]);
        $asm = User::factory()->asm()->inactive()->create(['name' => 'Dedi']);
        AsmAreaRotation::factory()->running()->create(['asm_id' => $asm->id, 'area_id' => $inactive->id]);

        $this->actingAs($this->master)->get('/master/areas')
            ->assertViewHas('stats', fn ($s) => $s['uncovered'] === 2)
            // ASM nonaktif tetap terlihat di kolom, dengan keterangan.
            ->assertSeeInOrder(['Asm Nonaktif', 'Dedi', '(nonaktif)'])
            ->assertSeeInOrder(['Selesai', 'Belum ada']);
    }

    public function test_index_filters_and_empty_states(): void
    {
        $this->actingAs($this->master)->get('/master/areas')
            ->assertSee('Belum ada area.')
            ->assertSee('href="'.route('master.areas.create').'"', false);

        Area::factory()->create(['name' => 'Mojosari', 'description' => 'Pasar besar']);
        Area::factory()->create(['name' => 'Sooko', 'is_active' => false]);

        $get = fn (string $q) => $this->actingAs($this->master)->get('/master/areas?'.$q)->assertOk();

        $get('q=pasar')->assertSee('Mojosari')->assertDontSee('Sooko')->assertSee('Menampilkan 1 dari 2 area');
        $get('status=nonaktif')->assertSee('Sooko')->assertDontSee('Mojosari');
        $get('status=aktif')->assertSee('Mojosari')->assertSee('Menampilkan 1 dari 2 area');
        $get('q=tidakada')->assertSee('Tidak ada area yang cocok dengan filter.');
        $get('status=ngawur')->assertSee('Menampilkan 2 dari 2 area');
    }

    public function test_index_paginates_15_per_page_and_keeps_filters(): void
    {
        Area::factory()->count(17)->create();

        $this->actingAs($this->master)->get('/master/areas?status=aktif')
            ->assertOk()
            ->assertViewHas('areas', fn ($p) => $p->count() === 15 && $p->total() === 17)
            ->assertSee('status=aktif&amp;page=2', false);
    }

    public function test_create_page_uses_shared_layout(): void
    {
        $this->actingAs($this->master)->get('/master/areas/create')
            ->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Tambah Area', 'Kembali ke daftar', 'relative z-10 -mt-16 sm:-mt-20', 'Data area', 'Nama area harus unik.'], false)
            ->assertSeeInOrder(['Nama area', 'Status', 'Area aktif', 'Keterangan', 'Batal', 'Simpan'])
            ->assertSee('role="switch"', false)
            ->assertDontSee('Ringkasan');
    }

    public function test_edit_page_shows_summary_card(): void
    {
        $area = Area::factory()->create(['name' => 'Mojosari']);
        $asm = User::factory()->asm()->create(['name' => 'Suwanto', 'username' => 'asm.suwanto']);
        AsmAreaRotation::factory()->running()->create(['asm_id' => $asm->id, 'area_id' => $area->id]);
        User::factory()->count(3)->create(['area_id' => $area->id]);

        $this->actingAs($this->master)->get("/master/areas/{$area->id}/edit")
            ->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Ubah Area', 'Mojosari', 'Kembali ke daftar', 'Data area'])
            ->assertSeeInOrder(['Ringkasan', 'ASM saat ini', 'Suwanto', '@asm.suwanto', 'Jumlah pengguna', '3', 'Dibuat', 'Terakhir diubah']);

        $empty = Area::factory()->create();
        $this->actingAs($this->master)->get("/master/areas/{$empty->id}/edit")
            ->assertSeeInOrder(['Ringkasan', 'ASM saat ini', 'Belum ada']);
    }

    public function test_flash_and_validation_still_work(): void
    {
        $this->actingAs($this->master)->post('/master/areas', ['name' => 'Gondang', 'is_active' => '1'])
            ->assertRedirect(route('master.areas.index'));

        $this->actingAs($this->master)->get('/master/areas')
            ->assertSeeInOrder(['MANAJEMEN', 'Area Gondang berhasil ditambahkan.', 'Total area']);

        $this->actingAs($this->master)->from('/master/areas/create')
            ->post('/master/areas', ['name' => 'Gondang'])
            ->assertSessionHasErrors(['name' => 'Nama area sudah dipakai.']);
    }
}
