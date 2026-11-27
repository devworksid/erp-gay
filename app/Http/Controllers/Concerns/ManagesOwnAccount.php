<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\Master\UpdateMasterPasswordRequest;
use App\Listeners\RecordLastLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Aksi akun sendiri yang sama di semua panel (master, ASM, ...): info login sebelumnya,
 * ganti password, dan keluar dari perangkat lain. Controller pemakai menentukan halaman
 * profil tujuan redirect lewat profileRoute().
 */
trait ManagesOwnAccount
{
    /** Nama route halaman profil panel ini, mis. 'master.profile.edit'. */
    abstract protected function profileRoute(): string;

    /**
     * "Login sebelumnya": nilai sebelum login sesi ini (disimpan listener RecordLastLogin).
     * Sesi yang dibuat sebelum fitur ini ada belum punya nilainya -> pakai data di tabel.
     *
     * @return array{0: ?Carbon, 1: ?string}
     */
    protected function previousLogin(Request $request): array
    {
        $user = $request->user();

        if ($request->session()->has(RecordLastLogin::SESSION_KEY)) {
            $previous = (array) $request->session()->get(RecordLastLogin::SESSION_KEY);

            return [filled($previous['at'] ?? null) ? Carbon::parse($previous['at']) : null, $previous['ip'] ?? null];
        }

        return [$user->last_login_at, $user->last_login_ip];
    }

    public function updatePassword(UpdateMasterPasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->validated('password'),
        ]);

        // Sesi saat ini tetap login: middleware AuthenticateSession menyimpan hash password
        // baru ke session ini di akhir request.
        $request->session()->regenerate();

        return redirect()->route($this->profileRoute())->with('success', 'Password berhasil diganti.');
    }

    public function logoutOtherDevices(Request $request): RedirectResponse
    {
        $request->validateWithBag('logoutOtherDevices', [
            'password' => ['required', 'string', 'current_password'],
        ], [
            'password.required' => 'Password saat ini wajib diisi.',
            'password.string' => 'Password saat ini tidak valid.',
            'password.current_password' => 'Password saat ini salah.',
        ]);

        // Hash password diperbarui -> sesi lain ditolak oleh middleware AuthenticateSession.
        Auth::logoutOtherDevices($request->input('password'));

        $request->session()->regenerate();

        // Session driver database: hapus juga baris sesi lain (termasuk sesi lama yang
        // belum menyimpan hash password), supaya langsung keluar.
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $request->user()->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return redirect()->route($this->profileRoute())->with('success', 'Sesi di perangkat lain sudah dikeluarkan.');
    }
}
