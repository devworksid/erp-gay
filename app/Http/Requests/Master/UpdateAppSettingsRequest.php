<?php

namespace App\Http\Requests\Master;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Identitas aplikasi (nama aplikasi, nama perusahaan, logo) oleh master.
 * Nama field = atribut name di form (app_name, company_name, logo, remove_logo).
 * Inisial pengganti logo dihitung otomatis dari nama aplikasi (SettingService::appInitials()).
 * Error disimpan di bag "appSettings".
 */
class UpdateAppSettingsRequest extends FormRequest
{
    protected $errorBag = 'appSettings';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = ['remove_logo' => $this->boolean('remove_logo')];

        foreach (['app_name', 'company_name'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim(preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:60'],
            'company_name' => ['required', 'string', 'max:100'],
            // SVG sengaja tidak diizinkan (bisa berisi script).
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'app_name.required' => 'Nama aplikasi wajib diisi.',
            'app_name.string' => 'Nama aplikasi tidak valid.',
            'app_name.max' => 'Nama aplikasi maksimal 60 karakter.',
            'company_name.required' => 'Nama perusahaan wajib diisi.',
            'company_name.string' => 'Nama perusahaan tidak valid.',
            'company_name.max' => 'Nama perusahaan maksimal 100 karakter.',
            'logo.file' => 'Logo harus berupa file gambar.',
            'logo.image' => 'Logo harus berupa gambar PNG, JPG, atau WEBP.',
            'logo.mimes' => 'Logo harus berupa gambar PNG, JPG, atau WEBP.',
            'logo.max' => 'Ukuran logo maksimal 1 MB.',
            'logo.uploaded' => 'Logo gagal diunggah. Pastikan ukurannya maksimal 1 MB.',
            'remove_logo.boolean' => 'Pilihan hapus logo tidak valid.',
        ];
    }
}
