<?php

namespace App\Http\Requests\Asm;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajukan titik lokasi outlet dari Tagging Map ASM (JSON). Pengajuan masuk ke Approval master
 * lewat OutletChangeRequestService::submit(); outlet TIDAK berubah sebelum disetujui.
 */
class OutletLocationRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason')) && trim($this->input('reason')) === '') {
            $this->merge(['reason' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'latitude'  => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'reason'    => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitude.required'  => 'Pilih titik di peta terlebih dulu.',
            'latitude.numeric'   => 'Latitude harus berupa angka.',
            'latitude.between'   => 'Latitude harus di antara -90 dan 90.',
            'longitude.required' => 'Pilih titik di peta terlebih dulu.',
            'longitude.numeric'  => 'Longitude harus berupa angka.',
            'longitude.between'  => 'Longitude harus di antara -180 dan 180.',
            'reason.string'      => 'Alasan tidak valid.',
            'reason.max'         => 'Alasan maksimal 300 karakter.',
        ];
    }
}
