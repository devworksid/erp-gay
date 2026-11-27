<?php

namespace App\Http\Requests\Visit;

use App\Enums\VisitResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Laporan & selesai kunjungan (semua role).
 */
class FinishVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['notes', 'latitude', 'longitude'] as $field) {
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
            'result' => ['required', Rule::enum(VisitResult::class)],
            'notes' => ['nullable', 'string', 'max:1000', Rule::requiredIf($this->input('result') === VisitResult::Lainnya->value)],
            'photos' => ['nullable', 'array', 'max:'.(int) config('visits.max_extra_photos', 3)],
            'photos.*' => ['image', 'max:'.(int) config('visits.photo_max_kb', 5120)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'result.required' => 'Pilih hasil kunjungan.',
            'result.enum' => 'Hasil kunjungan tidak valid.',
            'notes.required' => 'Catatan wajib diisi untuk hasil Lainnya.',
            'notes.string' => 'Catatan tidak valid.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
            'photos.array' => 'Foto tambahan tidak valid.',
            'photos.max' => 'Maksimal 3 foto tambahan.',
            'photos.*.image' => 'Foto tambahan harus berupa gambar.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 5 MB.',
            'photos.*.uploaded' => 'Foto gagal diunggah. Coba lagi.',
            'latitude.numeric' => 'Lokasi selesai tidak valid.',
            'longitude.numeric' => 'Lokasi selesai tidak valid.',
            'latitude.between' => 'Lokasi selesai tidak valid.',
            'longitude.between' => 'Lokasi selesai tidak valid.',
            'latitude.required_with' => 'Lokasi selesai tidak lengkap.',
            'longitude.required_with' => 'Lokasi selesai tidak lengkap.',
        ];
    }
}
