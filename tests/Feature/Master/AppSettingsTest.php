<?php

namespace Tests\Feature\Master;

use App\Models\Setting;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        app(SettingService::class)->flush();

        $this->master = User::factory()->master()->create(['username' => 'master']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'app_name' => 'ERP Sinar Jaya',
            'company_name' => 'PT Sinar Jaya Abadi',
        ], $overrides);
    }

    public function test_default_settings_are_seeded_by_migration(): void
    {
        $this->assertSame('ERP Global Artha Yasa', setting('app_name'));
        $this->assertSame('CV Global Artha Yasa', setting('company_name'));
        $this->assertNull(setting('app_logo_path'));
        // Singkatan logo tidak lagi disimpan: inisial dihitung dari nama aplikasi.
        $this->assertDatabaseMissing('settings', ['key' => 'app_initials']);
        $this->assertSame('EG', app(SettingService::class)->appInitials());
    }

    public function test_profile_page_shows_app_settings_card_and_sidebar_menu(): void
    {
        $this->actingAs($this->master)
            ->get('/master/profile')
            ->assertOk()
            ->assertSee('Identitas aplikasi')
            ->assertSee('Berlaku untuk seluruh pengguna: sidebar, judul tab browser, dan halaman login.')
            ->assertSee('Simpan pengaturan')
            ->assertSee('aria-label="Profil Saya"', false)
            ->assertSee('Panel Master')
            ->assertDontSee('Singkatan logo')
            ->assertDontSee('name="app_initials"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="app_name"', false)
            ->assertSee('name="company_name"', false)
            ->assertSee('name="logo"', false)
            ->assertSee('name="remove_logo"', false);
    }

    public function test_master_can_update_app_identity(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/master/profile')
            ->assertSessionHas('success', 'Identitas aplikasi berhasil diperbarui.');

        $this->assertDatabaseHas('settings', ['key' => 'app_name', 'value' => 'ERP Sinar Jaya']);
        $this->assertDatabaseHas('settings', ['key' => 'company_name', 'value' => 'PT Sinar Jaya Abadi']);
        $this->assertDatabaseMissing('settings', ['key' => 'app_initials']);
        $this->assertSame('ERP Sinar Jaya', config('app.name'));
    }

    public function test_new_name_appears_on_dashboard_sidebar_and_title(): void
    {
        $this->actingAs($this->master)->patch('/master/profile/app-settings', $this->payload());

        $this->actingAs($this->master)
            ->get('/master/dashboard')
            ->assertOk()
            ->assertSee('ERP Sinar Jaya')
            ->assertSee('<title>Dashboard · ERP Sinar Jaya</title>', false)
            ->assertSee('>ES</span>', false)
            ->assertDontSee('ERP Global Artha Yasa');
    }

    public function test_new_name_appears_on_login_page(): void
    {
        $this->actingAs($this->master)->patch('/master/profile/app-settings', $this->payload());
        auth()->logout();

        $this->get('/login')
            ->assertOk()
            ->assertSee('ERP Sinar Jaya')
            ->assertSee('PT Sinar Jaya Abadi')
            ->assertSee('&copy; '.date('Y').' PT Sinar Jaya Abadi', false)
            ->assertSee('<title>Masuk ke akun Anda · ERP Sinar Jaya</title>', false)
            ->assertDontSee('Global Artha Yasa');
    }

    public function test_settings_cache_is_refreshed_after_save(): void
    {
        // Isi cache dengan nilai lama.
        $this->assertSame('ERP Global Artha Yasa', setting('app_name'));
        $this->assertSame('ERP Global Artha Yasa', Cache::get(SettingService::CACHE_KEY)['app_name']);

        $this->actingAs($this->master)->patch('/master/profile/app-settings', $this->payload());

        $this->assertSame('ERP Sinar Jaya', setting('app_name'));
        $this->assertSame('ERP Sinar Jaya', Cache::get(SettingService::CACHE_KEY)['app_name']);
    }

    public function test_png_logo_can_be_uploaded_and_old_logo_is_deleted(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload([
                'logo' => UploadedFile::fake()->image('logo.png', 128, 128),
            ]))
            ->assertSessionHasNoErrors();

        $first = setting('app_logo_path');
        $this->assertStringStartsWith('branding/', $first);
        Storage::disk('public')->assertExists($first);

        $this->actingAs($this->master)
            ->get('/master/dashboard')
            ->assertSee(Storage::disk('public')->url($first), false);

        // Ganti logo: file lama dihapus.
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload([
                'logo' => UploadedFile::fake()->image('baru.webp', 64, 64),
            ]))
            ->assertSessionHasNoErrors();

        $second = setting('app_logo_path');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertExists($second);
        Storage::disk('public')->assertMissing($first);
    }

    public function test_svg_logo_is_rejected(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($this->master)
            ->from('/master/profile')
            ->patch('/master/profile/app-settings', $this->payload(['logo' => $svg]))
            ->assertRedirect('/master/profile')
            ->assertSessionHasErrorsIn('appSettings', 'logo');

        $this->assertNull(setting('app_logo_path'));
        $this->assertSame('ERP Global Artha Yasa', setting('app_name'));
    }

    public function test_logo_larger_than_1mb_is_rejected(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload([
                'logo' => UploadedFile::fake()->image('besar.png')->size(1500),
            ]))
            ->assertSessionHasErrorsIn('appSettings', ['logo' => 'Ukuran logo maksimal 1 MB.']);
    }

    public function test_logo_can_be_removed(): void
    {
        $this->actingAs($this->master)->patch('/master/profile/app-settings', $this->payload([
            'logo' => UploadedFile::fake()->image('logo.png', 64, 64),
        ]));
        $path = setting('app_logo_path');
        Storage::disk('public')->assertExists($path);

        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload(['remove_logo' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertNull(setting('app_logo_path'));
        Storage::disk('public')->assertMissing($path);

        // Sidebar kembali memakai inisial otomatis.
        $this->actingAs($this->master)->get('/master/dashboard')->assertSee('>ES</span>', false);
    }

    #[DataProvider('initialsCases')]
    public function test_initials_are_generated_from_app_name(string $name, string $expected): void
    {
        $this->assertSame($expected, app(SettingService::class)->appInitials($name));
    }

    public static function initialsCases(): array
    {
        return [
            'dua kata' => ['Dashboard ERP', 'DE'],
            'satu kata' => ['Sales', 'S'],
            'lebih dari dua kata' => ['ERP Global Artha Yasa', 'EG'],
            'huruf kecil & spasi ganda' => ['  sistem   gudang  ', 'SG'],
            'angka' => ['3 Sekawan', '3S'],
            'kosong' => ['', '?'],
        ];
    }

    public function test_saved_name_changes_initials_on_sidebar_and_login(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload(['app_name' => 'Dashboard ERP']))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->master)->get('/master/dashboard')->assertSee('>DE</span>', false);

        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('>DE</span>', false)->assertSee('Dashboard ERP');
    }

    public function test_app_initials_input_is_ignored_when_sent(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', $this->payload(['app_initials' => 'ABCD']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Identitas aplikasi berhasil diperbarui.');

        $this->assertDatabaseMissing('settings', ['key' => 'app_initials']);
        $this->assertSame('ES', app(SettingService::class)->appInitials());
    }

    public function test_app_settings_errors_use_own_error_bag(): void
    {
        $this->actingAs($this->master)
            ->from('/master/profile')
            ->patch('/master/profile/app-settings', ['app_name' => '', 'company_name' => ''])
            ->assertRedirect('/master/profile')
            ->assertSessionHasErrorsIn('appSettings', ['app_name', 'company_name']);

        // Bag lain (form profil, ganti password) tetap kosong.
        $errors = session('errors');
        $this->assertTrue($errors->getBag('default')->isEmpty());
        $this->assertTrue($errors->getBag('updateProfile')->isEmpty());
        $this->assertTrue($errors->getBag('updatePassword')->isEmpty());

        // Error tampil di kartu Identitas aplikasi, bukan di form profil.
        $this->actingAs($this->master)
            ->get('/master/profile')
            ->assertSee('Nama aplikasi wajib diisi.')
            ->assertSee('Nama perusahaan wajib diisi.');
    }

    public function test_required_fields_and_max_length(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile/app-settings', [
                'app_name' => str_repeat('a', 61),
                'company_name' => '',
            ])
            ->assertSessionHasErrorsIn('appSettings', [
                'app_name' => 'Nama aplikasi maksimal 60 karakter.',
                'company_name' => 'Nama perusahaan wajib diisi.',
            ]);
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_get_403_when_saving_settings(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)
            ->patch('/master/profile/app-settings', $this->payload())
            ->assertForbidden();

        $this->assertSame('ERP Global Artha Yasa', setting('app_name'));
    }

    public static function otherRoles(): array
    {
        return [
            'asm' => ['asm'],
            'sales' => ['sales'],
            'logistik' => ['logistik'],
        ];
    }

    public function test_app_still_works_when_settings_table_is_empty(): void
    {
        Setting::query()->delete();
        app(SettingService::class)->flush();

        $this->assertSame('ERP Global Artha Yasa', setting('app_name'));
        $this->assertSame('EG', app(SettingService::class)->appInitials());

        $this->get('/login')->assertOk()->assertSee('CV Global Artha Yasa');

        $this->actingAs($this->master)
            ->get('/master/dashboard')
            ->assertOk()
            ->assertSee('ERP Global Artha Yasa')
            ->assertSee('>EG</span>', false);

        $this->actingAs($this->master)->get('/master/profile')->assertOk();
    }

    public function test_setting_helper_returns_given_default_for_unknown_key(): void
    {
        $this->assertSame('x', setting('tidak_ada', 'x'));
        $this->assertNull(setting('tidak_ada'));
    }
}
