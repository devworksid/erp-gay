<?php

namespace App\Http\Requests\Asm;

use App\Enums\ConsignmentPaymentMethod;
use App\Models\ConsignmentDocument;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Catat pembayaran tagihan konsinyasi. Nominal <= sisa tagihan diperiksa di ConsignmentService.
 * amount dikirim sebagai angka polos (input Rupiah memformat tampilan saja); titik/spasi dibuang.
 */
class StoreConsignmentPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('amount'))) {
            $this->merge(['amount' => preg_replace('/[^\d]/', '', $this->input('amount'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString();

        return [
            'visit_id' => ['nullable', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'method' => ['required', Rule::in(ConsignmentPaymentMethod::values())],
            'proof' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('visits.photo_max_kb', 5120)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal wajib diisi.',
            'amount.integer' => 'Nominal harus berupa angka.',
            'amount.min' => 'Nominal harus lebih dari 0.',
            'amount.max' => 'Nominal terlalu besar.',
            'paid_at.required' => 'Tanggal bayar wajib diisi.',
            'paid_at.date_format' => 'Tanggal bayar tidak valid.',
            'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            'method.required' => 'Pilih metode pembayaran.',
            'method.in' => 'Metode pembayaran tidak valid.',
            'proof.required' => 'Bukti pembayaran (foto nota) wajib diunggah.',
            'proof.file' => 'Bukti pembayaran gagal diunggah.',
            'proof.image' => 'Bukti pembayaran harus berupa foto.',
            'proof.mimes' => 'Bukti pembayaran harus JPG, PNG, atau WEBP.',
            'proof.max' => 'Ukuran bukti pembayaran terlalu besar.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }
}
