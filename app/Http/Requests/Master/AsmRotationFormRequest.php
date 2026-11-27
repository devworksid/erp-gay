<?php

namespace App\Http\Requests\Master;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Aturan bersama form tambah & ubah rotasi area ASM.
 * Akses dibatasi middleware route (auth + role:master).
 */
abstract class AsmRotationFormRequest extends FormRequest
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
        return [
            // Hanya ASM yang aktif, disetujui, dan belum dihapus.
            'asm_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', User::ROLE_ASM)
                    ->where('is_active', true)
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->whereNull('deleted_at'),
            ],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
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
            'asm_id.required' => 'Pilih ASM.',
            'asm_id.integer' => 'ASM tidak valid.',
            'asm_id.exists' => 'ASM harus akun ASM yang aktif dan sudah disetujui.',
            'area_id.required' => 'Pilih area.',
            'area_id.integer' => 'Area tidak valid.',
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
