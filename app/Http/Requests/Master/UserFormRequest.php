<?php

namespace App\Http\Requests\Master;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Aturan bersama untuk form tambah & ubah pengguna (ASM / Logistik) oleh master.
 * Akses dibatasi oleh middleware route (auth + role:master).
 *
 * - Tambah: role dipilih di form (hanya ASM atau Logistik, lihat StoreUserRequest).
 * - Ubah: role dikunci, aturan memakai role akun yang sedang diubah.
 */
abstract class UserFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Akun yang sedang diubah (null saat tambah).
     */
    protected function managedUser(): ?User
    {
        $user = $this->route('managedUser');

        return $user instanceof User ? $user : null;
    }

    /**
     * Role yang dipakai untuk menentukan aturan: role akun (ubah) atau input role (tambah).
     */
    protected function targetRole(): ?string
    {
        if ($user = $this->managedUser()) {
            return $user->role;
        }

        $role = $this->input('role');

        return is_string($role) ? $role : null;
    }

    protected function prepareForValidation(): void
    {
        $data = [
            'is_active' => $this->boolean('is_active'),
        ];

        if (is_string($this->input('username'))) {
            $data['username'] = Str::lower(trim($this->input('username')));
        }

        if (is_string($this->input('name'))) {
            $data['name'] = trim(preg_replace('/\s+/', ' ', $this->input('name')));
        }

        // No HP: buang spasi, titik, tanda hubung, dan kurung; kosong -> null.
        if ($this->has('phone')) {
            $phone = preg_replace('/[\s.\-()]/', '', (string) $this->input('phone'));
            $data['phone'] = $phone === '' ? null : $phone;
        }

        // NIK: buang spasi dan tanda hubung.
        if (is_string($this->input('nik'))) {
            $nik = preg_replace('/[\s\-]/', '', $this->input('nik'));
            $data['nik'] = $nik === '' ? null : $nik;
        }

        // BNI: buang spasi dan tanda hubung.
        if ($this->has('bni_account_number') && $this->input('bni_account_number') !== null) {
            $bni = preg_replace('/[\s\-]/', '', (string) $this->input('bni_account_number'));
            $data['bni_account_number'] = $bni === '' ? null : $bni;
        }

        // Area kosong -> null (area opsional untuk Logistik).
        if ($this->input('area_id') === '') {
            $data['area_id'] = null;
        }

        $this->merge($data);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ignoreId = $this->managedUser()?->id;
        $isUpdate = $ignoreId !== null;

        return [
            'name'               => ['required', 'string', 'max:100'],
            'username'           => User::usernameRules($ignoreId),
            // Rule::unique ikut memeriksa akun yang di-soft delete.
            'email'              => ['nullable', 'email', Rule::unique('users', 'email')->ignore($ignoreId)],
            'nickname'           => ['nullable', 'string', 'max:30'],
            'phone'              => ['required', 'string', 'regex:'.User::PHONE_REGEX],
            // Area tugas opsional untuk ASM & Logistik. Area kerja ASM per periode diatur
            // lewat menu Rotasi Area ASM.
            'area_id'            => ['nullable', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'joined_at'          => ['required', 'date', 'before_or_equal:today'],
            'position'           => ['nullable', 'string', 'max:50'],
            'nik'                => $isUpdate
                ? ['nullable', 'regex:/^\d{16}$/']
                : ['required', 'regex:/^\d{16}$/'],
            'bni_account_number' => ['nullable', 'regex:/^\d{10}$/'],
            'is_active'          => ['boolean'],
        ];
    }

    /**
     * Keunikan NIK dicek lewat nik_hash (kolom nik terenkripsi tidak bisa dicek unik).
     * Akun yang di-soft delete ikut diperiksa supaya tidak bentrok saat dipulihkan.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $nik = $this->input('nik');

                if (! is_string($nik) || ! preg_match('/^\d{16}$/', $nik) || $validator->errors()->has('nik')) {
                    return;
                }

                $taken = User::withTrashed()
                    ->where('nik_hash', User::hashNik($nik))
                    ->when($this->managedUser(), fn ($q, User $user) => $q->whereKeyNot($user->id))
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('nik', 'NIK sudah terdaftar pada pengguna lain.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'              => 'Nama lengkap wajib diisi.',
            'name.max'                   => 'Nama lengkap maksimal 100 karakter.',
            'name.string'                => 'Nama lengkap tidak valid.',
            'username.required'          => 'Username wajib diisi.',
            'username.min'               => 'Username minimal 4 karakter.',
            'username.max'               => 'Username maksimal 30 karakter.',
            'username.regex'             => 'Username hanya boleh berisi huruf kecil, angka, titik, dan underscore.',
            'username.unique'            => 'Username ini sudah dipakai.',
            'username.string'            => 'Username tidak valid.',
            'email.email'                => 'Format email tidak valid.',
            'email.unique'               => 'Email ini sudah dipakai oleh pengguna lain.',
            'nickname.string'               => 'Nama panggilan tidak valid.',
            'nickname.max'               => 'Nama panggilan maksimal 30 karakter.',
            'phone.required'             => 'Nomor handphone wajib diisi.',
            'phone.regex'                => 'Nomor handphone harus diawali 08 atau +62 dan terdiri dari 10–15 digit.',
            'phone.string'               => 'Nomor handphone tidak valid.',
            'role.required'              => 'Pilih role pengguna.',
            'role.in'                    => 'Role harus ASM atau Logistik.',
            'area_id.integer'            => 'Area tugas tidak valid.',
            'area_id.exists'             => 'Area tugas harus area yang aktif.',
            'joined_at.required'         => 'Tanggal gabung wajib diisi.',
            'joined_at.date'             => 'Format tanggal gabung tidak valid.',
            'joined_at.before_or_equal'  => 'Tanggal gabung tidak boleh di masa depan.',
            'position.string'               => 'Jabatan tidak valid.',
            'position.max'               => 'Jabatan maksimal 50 karakter.',
            'nik.required'               => 'NIK (KTP) wajib diisi.',
            'nik.regex'                  => 'NIK harus terdiri dari 16 digit angka.',
            'bni_account_number.regex'   => 'Nomor rekening BNI harus terdiri dari 10 digit angka.',
            'is_active.boolean'          => 'Status aktif tidak valid.',
            'password.required'          => 'Password wajib diisi.',
            'password.min'               => 'Password minimal 8 karakter.',
            'password.confirmed'         => 'Konfirmasi password tidak cocok.',
            'password.string'            => 'Password tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name'               => 'nama lengkap',
            'username'           => 'username',
            'email'              => 'email',
            'nickname'           => 'nama panggilan',
            'phone'              => 'nomor handphone',
            'role'               => 'role',
            'area_id'            => 'area tugas',
            'joined_at'          => 'tanggal gabung',
            'position'           => 'jabatan',
            'nik'                => 'NIK',
            'bni_account_number' => 'nomor rekening BNI',
            'password'           => 'password',
        ];
    }
}
