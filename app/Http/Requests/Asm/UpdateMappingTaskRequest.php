<?php

namespace App\Http\Requests\Asm;

use App\Models\DailyTask;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ubah task (urutan, catatan, outlet, tanggal). Status & area outlet dicek di
 * TaskMappingService::update().
 */
class UpdateMappingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['sequence', 'notes'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'task_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.DailyTask::today()],
            'outlet_id' => ['required', 'integer'],
            'sequence' => ['nullable', 'integer', 'min:1', 'max:999'],
            'notes' => ['nullable', 'string', 'max:500'],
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
