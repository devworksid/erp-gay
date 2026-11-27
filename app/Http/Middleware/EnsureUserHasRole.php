<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi akses berdasarkan role user (master, asm, sales, logistik).
 *
 * Contoh: ->middleware('role:master') atau ->middleware('role:asm,logistik')
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Salah ketik nama role di definisi route langsung ketahuan, bukan diam-diam 403.
        $unknown = array_diff($roles, array_keys(User::ROLES));
        if ($roles === [] || $unknown !== []) {
            throw new InvalidArgumentException(
                'Role tidak dikenal di middleware role: '.implode(', ', $unknown ?: ['(kosong)'])
            );
        }

        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
