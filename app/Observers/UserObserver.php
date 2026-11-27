<?php

namespace App\Observers;

use App\Models\User;

class UserObserver
{
    /**
     * Isi nik_hash otomatis setiap kali NIK diisi/diubah, supaya keunikan NIK
     * bisa dicek tanpa mendekripsi seluruh data.
     */
    public function saving(User $user): void
    {
        if ($user->isDirty('nik')) {
            $user->nik_hash = User::hashNik($user->nik);
        }
    }
}
