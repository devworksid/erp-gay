<?php

namespace App\Http\Requests\Asm;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeaveRequestRequest extends FormRequest
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'asm';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(LeaveType::class)],
            'start_date' => ['required', 'date', 'after_or_equal:' . $this->getMinStartDate()],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
            'attachment' => [
                Rule::requiredIf(fn () => $this->input('type') === 'sakit'),
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:2048', // 2MB
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Jenis pengajuan wajib dipilih.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.after_or_equal' => $this->getStartDateMessage(),
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.max' => 'Alasan maksimal 500 karakter.',
            'attachment.required' => 'Lampiran wajib untuk pengajuan sakit.',
            'attachment.mimes' => 'Lampiran harus berupa file JPG, PNG, atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 2 MB.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Cek tumpang tindih dengan pengajuan lain yang pending atau approved
            if (! $validator->errors()->has('start_date') && ! $validator->errors()->has('end_date')) {
                $this->checkOverlap($validator);
            }
        });
    }

    /**
     * Tanggal mulai minimal berdasarkan jenis.
     */
    private function getMinStartDate(): string
    {
        $today = Carbon::now(self::TZ)->startOfDay();
        
        // Sakit boleh mundur 3 hari, cuti & izin tidak boleh lampau
        if ($this->input('type') === 'sakit') {
            return $today->copy()->subDays(3)->toDateString();
        }
        
        return $today->toDateString();
    }

    /**
     * Pesan error untuk start_date.
     */
    private function getStartDateMessage(): string
    {
        if ($this->input('type') === 'sakit') {
            return 'Tanggal mulai sakit maksimal 3 hari yang lalu.';
        }
        
        return 'Tanggal mulai tidak boleh di masa lampau.';
    }

    /**
     * Cek tumpang tindih dengan pengajuan lain.
     */
    private function checkOverlap($validator): void
    {
        $userId = $this->user()->id;
        $startDate = $this->input('start_date');
        $endDate = $this->input('end_date');
        
        $overlapping = LeaveRequest::query()
            ->where('user_id', $userId)
            ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
            ->where(function ($q) use ($startDate, $endDate) {
                $q->where('start_date', '<=', $endDate)
                  ->where('end_date', '>=', $startDate);
            })
            ->exists();
        
        if ($overlapping) {
            $validator->errors()->add(
                'start_date',
                'Tanggal yang dipilih tumpang tindih dengan pengajuan lain yang masih menunggu atau sudah disetujui.'
            );
        }
    }
}
