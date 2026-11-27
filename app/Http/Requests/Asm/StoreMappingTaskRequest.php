<?php

namespace App\Http\Requests\Asm;

use App\Models\DailyTask;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah task untuk banyak outlet sekaligus. Aturan area outlet (area sales pada tanggal task,
 * termasuk area ASM) & duplikat dicek di TaskMappingService::createMany().
 */
class StoreMappingTaskRequest extends FormRequest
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
            'task_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.DailyTask::today()],
            'sales_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', User::ROLE_SALES)
                    ->where('asm_id', $this->user()->id)
                    ->where('is_active', true)
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->whereNull('deleted_at'),
            ],
            'outlet_ids' => ['required', 'array', 'min:1', 'max:200'],
            'outlet_ids.*' => ['integer', 'distinct'],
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
