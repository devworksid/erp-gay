<?php

namespace App\Http\Requests\Asm;

use App\Models\User;
use App\Support\AsmScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Aturan bersama form tambah & ubah rotasi area Sales (panel ASM).
 * Akses dibatasi middleware route (auth + role:asm); kepemilikan rotasi lewat route binding.
 *
 * - Sales: role sales, asm_id = ASM yang login, aktif, approved, tidak terhapus.
 * - Area : hanya area milik ASM saat ini (AsmScope::areaIds()) yang aktif.
 */
abstract class SalesRotationFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['end_date', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field)) && trim($this->input($field)) === '') {
                $data[$field] = null;
            }
        }

        $this->merge($data);
    }

    /**
     * Aturan lengkap (rotasi baru / rotasi terjadwal).
     *
     * @return array<string, mixed>
     */
    protected function fullRules(): array
    {
        $asm = $this->user();

        return [
            'sales_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', User::ROLE_SALES)
                    ->where('asm_id', $asm->id)
                    ->where('is_active', true)
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->whereNull('deleted_at'),
            ],
            'area_id' => [
                'required',
                'integer',
                Rule::in(AsmScope::for($asm)->areaIds()),
                Rule::exists('areas', 'id')->where('is_active', true),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sales_id.required' => 'Pilih sales.',
            'sales_id.integer' => 'Sales tidak valid.',
            'sales_id.exists' => 'Sales harus sales milik Anda yang aktif dan sudah disetujui.',
            'area_id.required' => 'Pilih area.',
            'area_id.integer' => 'Area tidak valid.',
            'area_id.in' => 'Area harus salah satu area Anda.',
            'area_id.exists' => 'Area harus area yang aktif.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date' => 'Format tanggal mulai tidak valid.',
            'end_date.date' => 'Format tanggal selesai tidak valid.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'notes.string' => 'Catatan tidak valid.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
            'end_previous.boolean' => 'Pilihan akhiri rotasi sebelumnya tidak valid.',
        ];
    }
}
