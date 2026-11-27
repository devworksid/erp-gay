<?php

namespace App\Http\Requests\Master;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengaturan absensi (jam masuk dan toleransi keterlambatan) oleh master.
 * Error disimpan di bag "attendanceSettings".
 */
class UpdateAttendanceSettingsRequest extends FormRequest
{
    protected $errorBag = 'attendanceSettings';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('attendance_start_time'))) {
            $data['attendance_start_time'] = trim($this->input('attendance_start_time'));
        }

        if (is_numeric($this->input('attendance_late_tolerance'))) {
            $data['attendance_late_tolerance'] = (int) $this->input('attendance_late_tolerance');
        }

        $this->merge($data);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'attendance_start_time' => ['required', 'string', 'regex:/^([0-1][0-9]|2[0-3]):[0-5][0-9]$/'],
            'attendance_late_tolerance' => ['required', 'integer', 'min:0', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'attendance_start_time.required' => 'Jam masuk wajib diisi.',
            'attendance_start_time.string' => 'Format jam masuk tidak valid.',
            'attendance_start_time.regex' => 'Jam masuk harus dalam format HH:MM (00:00 - 23:59).',
            'attendance_late_tolerance.required' => 'Toleransi wajib diisi.',
            'attendance_late_tolerance.integer' => 'Toleransi harus berupa angka.',
            'attendance_late_tolerance.min' => 'Toleransi minimal 0 menit.',
            'attendance_late_tolerance.max' => 'Toleransi maksimal 120 menit.',
        ];
    }
}
