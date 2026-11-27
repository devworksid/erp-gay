<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('name="username"', false);
        $response->assertDontSee('name="email"', false);
        $response->assertSee('Lupa password? Hubungi administrator.');
    }

    public function test_users_can_authenticate_using_username(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        // Factory default = sales -> panel Sales.
        $response->assertRedirect(route('sales.dashboard', absolute: false));
    }

    public function test_username_login_is_case_insensitive(): void
    {
        User::factory()->create(['username' => 'budi.santoso']);

        $this->post('/login', [
            'username' => '  Budi.Santoso ',
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['username' => 'Username atau password salah.']);
    }

    public function test_users_can_not_authenticate_with_unknown_username(): void
    {
        $response = $this->from('/login')->post('/login', [
            'username' => 'tidak.ada',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['username' => 'Username atau password salah.']);
    }

    public function test_login_is_rate_limited_per_username(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => $user->username, 'password' => 'wrong-password']);
        }

        $response = $this->post('/login', ['username' => strtoupper($user->username), 'password' => 'password']);

        $this->assertGuest();
        $response->assertSessionHasErrors('username');
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', session('errors')->first('username'));
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
