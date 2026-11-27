<?php

namespace App\Http\Requests\Asm;

use App\Models\DailyTask;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Salin jadwal dari satu tanggal ke tanggal lain. Sales yang bukan milik ASM diabaikan oleh
 * TaskMappingService::copyFromDate().
 */
class CopyMappingTaskRequest extends FormRequest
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
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.DailyTask::today(), 'different:from'],
            'sales_ids' => ['required', 'array', 'min:1'],
            'sales_ids.*' => ['integer', 'distinct'],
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
