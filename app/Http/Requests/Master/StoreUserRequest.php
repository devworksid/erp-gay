<?php

namespace App\Http\Requests\Master;

use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Tambah akun oleh Master: hanya ASM atau Logistik.
 * Akun Sales dibuat oleh ASM dan disetujui Master lewat halaman Approval.
 */
class StoreUserRequest extends UserFormRequest
{
    /**
     * Role di luar ASM/Logistik (mis. "sales") cukup ditolak lewat aturan role.
     */
    protected function targetRole(): ?string
    {
        $role = parent::targetRole();

        return in_array($role, User::MANAGEABLE_ROLES, true) ? $role : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'role'     => ['required', Rule::in(User::MANAGEABLE_ROLES)],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
