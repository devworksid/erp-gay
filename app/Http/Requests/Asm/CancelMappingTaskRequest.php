<?php

namespace App\Http\Requests\Asm;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Batalkan task: alasan wajib. Aturan status dicek di TaskMappingService::cancel().
 */
class CancelMappingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cancelled_reason'))) {
            $this->merge(['cancelled_reason' => trim($this->input('cancelled_reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cancelled_reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return MappingTaskMessages::all();
    }
}
