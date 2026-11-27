<?php

namespace Tests\Feature\Master;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create([
            'name' => 'Master Utama',
            'username' => 'master',
            'email' => 'master@example.com',
        ]);
    }

    public function test_master_can_open_profile_page(): void
    {
        $this->actingAs($this->master)
            ->get('/master/profile')
            ->assertOk()
            ->assertSee('Profil Saya')
            ->assertSee('Master Utama')
            ->assertSee('@master')
            ->assertSee('Username tidak bisa diubah.')
            ->assertSee('Keluar dari perangkat lain')
            ->assertSee(route('master.profile.edit'), false);
    }

    public function test_breeze_profile_redirects_master_to_master_profile(): void
    {
        $this->actingAs($this->master)
            ->get('/profile')
            ->assertRedirect('/master/profile');
    }

    public function test_master_can_update_profile_and_username_is_not_changed(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile', [
                'name' => '  Budi   Master ',
                'nickname' => 'Budi',
                'email' => 'budi@example.com',
                'phone' => '0812-3456-7890',
                'username' => 'username.baru',
                'role' => 'sales',
                'is_active' => false,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/master/profile')
            ->assertSessionHas('success', 'Profil berhasil diperbarui.');

        $this->master->refresh();
        $this->assertSame('Budi Master', $this->master->name);
        $this->assertSame('Budi', $this->master->nickname);
        $this->assertSame('budi@example.com', $this->master->email);
        $this->assertSame('081234567890', $this->master->phone);
        $this->assertSame('master', $this->master->username);
        $this->assertSame('master', $this->master->role);
        $this->assertTrue($this->master->is_active);
    }

    public function test_duplicate_email_is_rejected_including_soft_deleted_accounts(): void
    {
        User::factory()->asm()->create(['email' => 'dipakai@example.com']);
        User::factory()->asm()->create(['email' => 'terhapus@example.com'])->delete();

        foreach (['dipakai@example.com', 'terhapus@example.com'] as $email) {
            $this->actingAs($this->master)
                ->from('/master/profile')
                ->patch('/master/profile', ['name' => 'Master Utama', 'email' => $email])
                ->assertRedirect('/master/profile')
                ->assertSessionHasErrorsIn('updateProfile', ['email' => 'Email ini sudah dipakai oleh pengguna lain.']);
        }

        $this->assertSame('master@example.com', $this->master->refresh()->email);
    }

    public function test_master_can_keep_own_email(): void
    {
        $this->actingAs($this->master)
            ->patch('/master/profile', ['name' => 'Master Utama', 'email' => 'master@example.com'])
            ->assertSessionHasNoErrors();
    }

    #[DataProvider('invalidPhones')]
    public function test_invalid_phone_is_rejected(string $phone): void
    {
        $this->actingAs($this->master)
            ->from('/master/profile')
            ->patch('/master/profile', ['name' => 'Master Utama', 'phone' => $phone])
            ->assertSessionHasErrorsIn('updateProfile', 'phone');
    }

    public static function invalidPhones(): array
    {
        return [
            'tidak diawali 08/+62' => ['0712345678'],
            'terlalu pendek' => ['08123'],
            'terlalu panjang' => ['0812345678901234'],
            'huruf' => ['08abcdefghij'],
        ];
    }

    public function test_password_change_fails_with_wrong_current_password(): void
    {
        $this->actingAs($this->master)
            ->from('/master/profile')
            ->put('/master/profile/password', [
                'current_password' => 'salah-password',
                'password' => 'password-baru-123',
                'password_confirmation' => 'password-baru-123',
            ])
            ->assertRedirect('/master/profile')
            ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Password saat ini salah.'])
            ->assertSessionDoesntHaveErrors('updateProfile');

        $this->assertTrue(Hash::check('password', $this->master->refresh()->password));
    }

    public function test_password_change_succeeds_and_session_stays_logged_in(): void
    {
        $this->actingAs($this->master)
            ->put('/master/profile/password', [
                'current_password' => 'password',
                'password' => 'password-baru-123',
                'password_confirmation' => 'password-baru-123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/master/profile')
            ->assertSessionHas('success', 'Password berhasil diganti.');

        $this->assertTrue(Hash::check('password-baru-123', $this->master->refresh()->password));
        $this->assertAuthenticatedAs($this->master);

        $this->get('/master/profile')->assertOk();
    }

    public function test_new_password_must_differ_from_old_password(): void
    {
        $this->actingAs($this->master)
            ->from('/master/profile')
            ->put('/master/profile/password', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertSessionHasErrorsIn('updatePassword', ['password' => 'Password baru tidak boleh sama dengan password lama.']);
    }

    public function test_new_password_must_be_confirmed_and_min_8(): void
    {
        $this->actingAs($this->master)
            ->from('/master/profile')
            ->put('/master/profile/password', [
                'current_password' => 'password',
                'password' => 'pendek',
                'password_confirmation' => 'beda',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_logout_other_devices_requires_correct_password(): void
    {
        $hash = $this->master->password;

        $this->actingAs($this->master)
            ->from('/master/profile')
            ->post('/master/profile/logout-others', ['password' => 'salah-password'])
            ->assertRedirect('/master/profile')
            ->assertSessionHasErrorsIn('logoutOtherDevices', ['password' => 'Password saat ini salah.']);

        $this->assertSame($hash, $this->master->refresh()->password);

        $this->actingAs($this->master)
            ->post('/master/profile/logout-others', ['password' => ''])
            ->assertSessionHasErrorsIn('logoutOtherDevices', ['password' => 'Password saat ini wajib diisi.']);
    }

    public function test_logout_other_devices_succeeds_with_correct_password(): void
    {
        $hash = $this->master->password;

        $this->actingAs($this->master)
            ->post('/master/profile/logout-others', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/master/profile')
            ->assertSessionHas('success', 'Sesi di perangkat lain sudah dikeluarkan.');

        // Hash password diperbarui (sesi lain jadi tidak valid), password tetap sama.
        $this->master->refresh();
        $this->assertNotSame($hash, $this->master->password);
        $this->assertTrue(Hash::check('password', $this->master->password));
        $this->assertAuthenticatedAs($this->master);
    }

    public function test_master_cannot_delete_own_account(): void
    {
        $this->actingAs($this->master)
            ->delete('/profile', ['password' => 'password'])
            ->assertForbidden();

        $this->assertNotSoftDeleted($this->master);
    }

    public function test_login_records_last_login_and_keeps_previous_value_in_session(): void
    {
        $this->master->forceFill([
            'last_login_at' => now()->subDay(),
            'last_login_ip' => '10.0.0.5',
        ])->saveQuietly();

        $this->post('/login', ['username' => 'master', 'password' => 'password'])
            ->assertRedirect(route('master.dashboard', absolute: false));

        $this->master->refresh();
        $this->assertNotNull($this->master->last_login_at);
        $this->assertTrue($this->master->last_login_at->isToday());
        $this->assertSame('127.0.0.1', $this->master->last_login_ip);

        // Halaman profil menampilkan login SEBELUMNYA (IP lama), bukan login barusan.
        $this->get('/master/profile')
            ->assertOk()
            ->assertSee('IP 10.0.0.5');
    }

    public function test_first_login_shows_dash_for_previous_login(): void
    {
        $this->post('/login', ['username' => 'master', 'password' => 'password']);

        $this->assertNotNull($this->master->refresh()->last_login_at);

        $this->get('/master/profile')
            ->assertOk()
            ->assertDontSee('IP 127.0.0.1');
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_get_403_on_master_profile(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get('/master/profile')->assertForbidden();
        $this->actingAs($user)->patch('/master/profile', ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->put('/master/profile/password', [])->assertForbidden();
        $this->actingAs($user)->post('/master/profile/logout-others', [])->assertForbidden();
    }

    public static function otherRoles(): array
    {
        return [
            'asm' => ['asm'],
            'sales' => ['sales'],
            'logistik' => ['logistik'],
        ];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/master/profile')->assertRedirect('/login');
    }
}
