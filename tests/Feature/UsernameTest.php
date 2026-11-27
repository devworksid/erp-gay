<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_username_is_stored_in_lowercase(): void
    {
        $user = User::factory()->create(['username' => '  Admin.Gudang ']);

        $this->assertSame('admin.gudang', $user->refresh()->username);
    }

    public function test_dashboard_does_not_require_email_verification(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/sales/dashboard')
            ->assertOk();
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function usernameProvider(): array
    {
        return [
            'valid sederhana' => ['admin', true],
            'valid titik & underscore' => ['budi.santoso_01', true],
            'tepat 4 karakter' => ['abcd', true],
            'tepat 30 karakter' => [str_repeat('a', 30), true],
            'terlalu pendek' => ['abc', false],
            'terlalu panjang' => [str_repeat('a', 31), false],
            'huruf besar' => ['Admin', false],
            'spasi' => ['budi santoso', false],
            'karakter lain' => ['budi-santoso', false],
            'email' => ['budi@contoh.id', false],
        ];
    }

    #[DataProvider('usernameProvider')]
    public function test_username_rules(string $username, bool $valid): void
    {
        $validator = Validator::make(['username' => $username], ['username' => User::usernameRules()]);

        $this->assertSame($valid, $validator->passes(), "Username '{$username}'");
    }

    public function test_username_must_be_unique(): void
    {
        User::factory()->create(['username' => 'admin']);

        $validator = Validator::make(['username' => 'admin'], ['username' => User::usernameRules()]);

        $this->assertFalse($validator->passes());
    }
}
