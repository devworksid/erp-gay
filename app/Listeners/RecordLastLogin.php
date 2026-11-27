<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Catat waktu & IP login terakhir di tabel users.
 *
 * Nilai SEBELUMNYA disimpan dulu di session (key "previous_login") supaya halaman profil
 * bisa menampilkan "Login sebelumnya", bukan login yang baru saja terjadi.
 * Didaftarkan otomatis lewat event discovery (folder app/Listeners).
 */
class RecordLastLogin
{
    public const SESSION_KEY = 'previous_login';

    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $user = $event->user;

        if ($this->request->hasSession()) {
            $this->request->session()->put(self::SESSION_KEY, [
                'at' => $user->last_login_at?->toIso8601String(),
                'ip' => $user->last_login_ip,
            ]);
        }

        // Tanpa mengubah updated_at dan tanpa memicu observer.
        User::withoutTimestamps(fn () => $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $this->request->ip(),
        ])->saveQuietly());
    }
}
