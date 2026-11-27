<?php

namespace App\Http\Requests\Asm;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Simpan lapor terjual konsinyasi. items = [product_id => qty].
 * Batas qty (<= stok konsinyasi tersedia) dan kunjungan diperiksa di ConsignmentService.
 *
 * Pembayaran: nominal wajib diisi, boleh 0 (terjual tapi belum dibayar). Tanggal & bukti
 * (nota lunas) hanya wajib bila nominal > 0; bila 0 keduanya diabaikan. Batas atas
 * (total terjual & sisa tagihan) diperiksa di ConsignmentService.
 */
class StoreConsignmentReportRequest extends StoreConsignmentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $unpaid = fn () => ! $this->hasPayment();

        return array_merge(parent::rules(), [
            'payment_amount' => ['required', 'integer', 'min:0'],
            'paid_at' => [Rule::excludeIf($unpaid), 'required', 'date', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_proof' => [Rule::excludeIf($unpaid), 'required', File::types(['jpg', 'jpeg', 'png', 'pdf'])->max(2 * 1024)],
            'payment_notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /** Nominal pembayaran > 0 (angka bulat valid). */
    public function hasPayment(): bool
    {
        $amount = $this->input('payment_amount');

        return is_scalar($amount) && filter_var($amount, FILTER_VALIDATE_INT) !== false && (int) $amount > 0;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'payment_amount.required' => 'Nominal pembayaran wajib diisi (isi 0 bila belum dibayar).',
            'payment_amount.integer' => 'Nominal harus berupa angka.',
            'payment_amount.min' => 'Nominal tidak boleh negatif.',
            'paid_at.required' => 'Tanggal pembayaran wajib diisi bila ada pembayaran.',
            'paid_at.date' => 'Tanggal pembayaran tidak valid.',
            'paid_at.date_format' => 'Format tanggal harus Y-m-d.',
            'paid_at.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
            'payment_proof.required' => 'Bukti pembayaran (nota lunas) wajib diunggah bila ada pembayaran.',
            'payment_proof.mimes' => 'Bukti harus berupa file JPG, PNG, atau PDF.',
            'payment_proof.max' => 'Ukuran bukti maksimal 2 MB.',
            'payment_notes.max' => 'Catatan pembayaran maksimal 500 karakter.',
        ]);
    }
}
