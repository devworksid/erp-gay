<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;

/**
 * Siapa boleh melihat kunjungan (termasuk fotonya): pemilik kunjungan, ASM atasan pemilik
 * (users.asm_id), dan master. Selain itu ditolak.
 */
class VisitPolicy
{
    public function view(User $user, Visit $visit): bool
    {
        if ($user->isMaster() || (int) $visit->user_id === (int) $user->id) {
            return true;
        }

        if (! $user->isAsm()) {
            return false;
        }

        $owner = $visit->user()->first(['id', 'asm_id']);

        return $owner !== null && (int) $owner->asm_id === (int) $user->id;
    }

    /** Ubah (laporan, selesai, batal): hanya pemilik kunjungan. */
    public function update(User $user, Visit $visit): bool
    {
        return (int) $visit->user_id === (int) $user->id;
    }
}
