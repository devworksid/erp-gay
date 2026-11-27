<?php

namespace App\Http\Requests\Master;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ubah profil sendiri oleh master (nama, nama panggilan, email, no HP).
 * Username, role, dan status tidak ada di aturan, jadi diabaikan walau dikirim
 * (controller hanya menyimpan data yang tervalidasi).
 * Error disimpan di bag "updateProfile".
 */
class UpdateMasterProfileRequest extends FormRequest
{
    protected $errorBag = 'updateProfile';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('name'))) {
            $data['name'] = trim(preg_replace('/\s+/', ' ', $this->input('name')));
        }

        if ($this->has('nickname')) {
            $nickname = trim((string) $this->input('nickname'));
            $data['nickname'] = $nickname === '' ? null : $nickname;
        }

        if ($this->has('email')) {
            $email = trim((string) $this->input('email'));
            $data['email'] = $email === '' ? null : $email;
        }

        // No HP: buang spasi, titik, tanda hubung, dan kurung; kosong -> null.
        if ($this->has('phone')) {
            $phone = preg_replace('/[\s.\-()]/', '', (string) $this->input('phone'));
            $data['phone'] = $phone === '' ? null : $phone;
        }

        $this->merge($data);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'nickname' => ['nullable', 'string', 'max:30'],
            // Rule::unique memeriksa tabel langsung, jadi akun yang di-soft delete ikut dicek.
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'phone' => ['nullable', 'string', 'regex:'.User::PHONE_REGEX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.string' => 'Nama lengkap tidak valid.',
            'name.max' => 'Nama lengkap maksimal 100 karakter.',
            'nickname.string' => 'Nama panggilan tidak valid.',
            'nickname.max' => 'Nama panggilan maksimal 30 karakter.',
            'email.string' => 'Email tidak valid.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 255 karakter.',
            'email.unique' => 'Email ini sudah dipakai oleh pengguna lain.',
            'phone.string' => 'Nomor HP tidak valid.',
            'phone.regex' => 'Nomor HP harus diawali 08 atau +62 dan terdiri dari 10–15 digit.',
        ];
    }
}
