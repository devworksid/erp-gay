<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langsung keluarkan user yang sedang login jika akunnya tidak boleh dipakai lagi:
 * dinonaktifkan, masih menunggu approval, ditolak, atau dihapus (soft delete).
 * Setelah itu arahkan ke halaman login dengan pesan.
 *
 * Dipasang di grup middleware "web" (bootstrap/app.php), jadi berlaku untuk semua
 * route yang butuh login. Untuk tamu middleware ini tidak melakukan apa-apa.
 */
class EnsureUserIsActive
{
    public const MESSAGE = 'Akun Anda dinonaktifkan. Hubungi administrator.';

    public const PENDING_MESSAGE = 'Akun Anda masih menunggu persetujuan Master.';

    public const REJECTED_MESSAGE = 'Pengajuan akun Anda ditolak. Hubungi ASM Anda.';

    /** Akun terhapus memakai pesan yang sama dengan username/password salah. */
    public const DELETED_MESSAGE = 'Username atau password salah.';

    /**
     * Alasan akun ini tidak boleh dipakai login, atau null jika boleh.
     */
    public static function blockedMessage(User $user): ?string
    {
        return match (true) {
            $user->trashed() => self::DELETED_MESSAGE,
            $user->isPendingApproval() => self::PENDING_MESSAGE,
            $user->isRejected() => self::REJECTED_MESSAGE,
            $user->is_active === false => self::MESSAGE,
            default => null,
        };
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ($message = self::blockedMessage($user)) !== null) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, $message);
            }

            return redirect()->route('login')->withErrors(['username' => $message]);
        }

        return $next($request);
    }
}
