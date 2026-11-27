<?php

namespace App\Http\Requests\Asm;

use App\Http\Requests\Master\UserFormRequest;
use App\Models\User;
use App\Support\AsmScope;
use Illuminate\Validation\Rule;

/**
 * Form Request ASM untuk mengajukan / merevisi akun Sales.
 *
 * Validasi sama dengan form pengguna master (username unik termasuk akun terhapus,
 * NIK 16 digit unik lewat nik_hash, no HP, tanggal gabung, dll. — diwarisi dari
 * Master\UserFormRequest tanpa mengubahnya), dengan perbedaan:
 * - tanpa role & tanpa status aktif (akun selalu Sales, aktif, menunggu approval Master);
 * - area tugas WAJIB dan hanya area ASM saat ini (rotasi yang berjalan hari ini);
 * - password wajib saat mengajukan; saat revisi opsional (kosong = tidak diubah).
 */
class SalesAccountRequest extends UserFormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAsm();
    }

    /** Akun yang direvisi (null saat mengajukan baru). */
    protected function managedUser(): ?User
    {
        $user = $this->route('salesAccount');

        return $user instanceof User ? $user : null;
    }

    protected function targetRole(): ?string
    {
        return User::ROLE_SALES;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['is_active']);

        $rules['area_id'] = ['required', 'integer', Rule::in(AsmScope::for($this->user())->areaIds())];
        $rules['password'] = $this->managedUser()
            ? ['nullable', 'string', 'min:8', 'confirmed']
            : ['required', 'string', 'min:8', 'confirmed'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'area_id.required' => 'Pilih area tugas.',
            'area_id.in' => 'Area tugas harus salah satu area Anda.',
        ] + parent::messages();
    }
}
