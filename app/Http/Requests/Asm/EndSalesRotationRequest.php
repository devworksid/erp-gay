<?php

namespace App\Http\Requests\Asm;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Akhiri rotasi sales yang berjalan. Batas tanggal (>= mulai, <= hari ini) dicek di SalesRotationService.
 */
class EndSalesRotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'end_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_date.date' => 'Format tanggal selesai tidak valid.',
        ];
    }
}
