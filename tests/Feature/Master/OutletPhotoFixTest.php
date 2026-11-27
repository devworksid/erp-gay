<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OutletPhotoFixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_upload_is_stored_on_public_disk_not_local(): void
    {
        $master = User::factory()->master()->create();
        $area = Area::factory()->create();

        $this->actingAs($master)->post(route('master.outlets.store'), [
            'name' => 'Toko Foto',
            'type' => 'toko',
            'area_id' => $area->id,
            'address' => 'Jl. Contoh 1',
            'order_status' => 'belum_order',
            'is_active' => '1',
            'photo' => UploadedFile::fake()->image('depan.jpg'),
        ])->assertSessionHasNoErrors();

        $path = Outlet::sole()->photo_path;
        $this->assertMatchesRegularExpression('#^outlets/[^/]+\.jpg$#', $path);
        Storage::disk('public')->assertExists($path);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(Storage::disk('public')->url($path), Outlet::sole()->photo_url);
    }

    public function test_command_moves_misplaced_files_and_fixes_paths(): void
    {
        // 1) Tersimpan di disk local (storage/app/private/outlets).
        Storage::disk('local')->put('outlets/a.jpg', 'A');
        $private = Outlet::factory()->create(['photo_path' => 'outlets/a.jpg']);

        // 2) Path diawali "public/" padahal file ada di disk public.
        Storage::disk('public')->put('outlets/b.jpg', 'B');
        $prefixed = Outlet::factory()->create(['photo_path' => 'public/outlets/b.jpg']);

        // 3) Sudah benar.
        Storage::disk('public')->put('outlets/c.jpg', 'C');
        $ok = Outlet::factory()->create(['photo_path' => 'outlets/c.jpg']);
        $okUpdatedAt = $ok->updated_at;

        // 4) File hilang.
        $missing = Outlet::factory()->create(['photo_path' => 'outlets/hilang.jpg']);

        // Dry run: tidak mengubah apa pun.
        $this->artisan('outlets:fix-photos', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('local')->assertExists('outlets/a.jpg');
        $this->assertSame('public/outlets/b.jpg', $prefixed->refresh()->photo_path);

        $this->artisan('outlets:fix-photos')
            ->expectsOutputToContain('Sudah benar: 1, diperbaiki: 2, file hilang: 1.')
            ->assertSuccessful();

        Storage::disk('local')->assertMissing('outlets/a.jpg');
        $this->assertSame('A', Storage::disk('public')->get('outlets/a.jpg'));
        $this->assertSame('outlets/a.jpg', $private->refresh()->photo_path);
        $this->assertSame('outlets/b.jpg', $prefixed->refresh()->photo_path);
        $this->assertSame('outlets/c.jpg', $ok->refresh()->photo_path);
        $this->assertTrue($ok->updated_at->equalTo($okUpdatedAt));
        $this->assertSame('outlets/hilang.jpg', $missing->refresh()->photo_path);
    }

    public function test_missing_photo_file_falls_back_to_initial_box(): void
    {
        $master = User::factory()->master()->create();
        $outlet = Outlet::factory()->create(['name' => 'Sumber Rejeki', 'photo_path' => 'outlets/hilang.jpg']);

        $this->assertNull($outlet->photo_url);

        $this->actingAs($master)->get(route('master.outlets.show', $outlet))
            ->assertOk()
            ->assertDontSee('outlets/hilang.jpg')
            ->assertSee('>S</span>', false);
    }
}
