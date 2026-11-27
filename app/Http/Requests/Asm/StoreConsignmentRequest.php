<?php

namespace App\Http\Requests\Asm;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan titip konsinyasi. items = [product_id => qty].
 * Produk approved & aktif, stok area tersedia, dan kunjungan diperiksa di ConsignmentService.
 */
class StoreConsignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'visit_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu produk.',
            'items.min' => 'Pilih minimal satu produk.',
            'items.array' => 'Pilih minimal satu produk.',
            'items.*.required' => 'Jumlah produk wajib diisi.',
            'items.*.integer' => 'Jumlah harus berupa angka.',
            'items.*.min' => 'Jumlah minimal 1.',
            'items.*.max' => 'Jumlah terlalu besar.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }
}
