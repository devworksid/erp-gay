<?php

namespace App\Http\Requests\Asm;

use App\Enums\ConsignmentCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Simpan retur konsinyasi. items = [product_id => [qty, condition]], reason wajib.
 * Batas qty (<= stok konsinyasi tersedia) dan kunjungan diperiksa di ConsignmentService.
 */
class StoreConsignmentReturnRequest extends FormRequest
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
            'items.*' => ['required', 'array'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.condition' => ['required', Rule::in(ConsignmentCondition::values())],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Pilih minimal satu produk.',
            'items.min' => 'Pilih minimal satu produk.',
            'items.array' => 'Pilih minimal satu produk.',
            'items.*.array' => 'Data produk tidak valid.',
            'items.*.qty.required' => 'Jumlah produk wajib diisi.',
            'items.*.qty.integer' => 'Jumlah harus berupa angka.',
            'items.*.qty.min' => 'Jumlah minimal 1.',
            'items.*.qty.max' => 'Jumlah terlalu besar.',
            'items.*.condition.required' => 'Pilih kondisi barang (baik/rusak).',
            'items.*.condition.in' => 'Pilih kondisi barang (baik/rusak).',
            'reason.required' => 'Alasan retur wajib diisi.',
            'reason.max' => 'Alasan maksimal 1000 karakter.',
        ];
    }
}
