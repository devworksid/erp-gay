<?php

namespace App\Http\Requests\Visit;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Check-in kunjungan (semua role). Aturan jarak, akurasi, area & kunjungan aktif dicek di VisitService.
 */
class CheckInVisitRequest extends FormRequest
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
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:100000'],
            'photo' => ['required', 'image', 'max:'.(int) config('visits.photo_max_kb', 5120)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitude.required' => 'Lokasi belum didapat. Izinkan akses lokasi lalu tunggu sebentar.',
            'longitude.required' => 'Lokasi belum didapat. Izinkan akses lokasi lalu tunggu sebentar.',
            'accuracy.required' => 'Akurasi GPS belum didapat. Tunggu sebentar.',
            'latitude.numeric' => 'Lokasi tidak valid.',
            'longitude.numeric' => 'Lokasi tidak valid.',
            'accuracy.numeric' => 'Akurasi GPS tidak valid.',
            'latitude.between' => 'Lokasi tidak valid.',
            'longitude.between' => 'Lokasi tidak valid.',
            'accuracy.min' => 'Akurasi GPS tidak valid.',
            'accuracy.max' => 'Akurasi GPS tidak valid.',
            'photo.required' => 'Ambil foto toko terlebih dulu.',
            'photo.image' => 'File foto harus berupa gambar.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
            'photo.uploaded' => 'Foto gagal diunggah. Coba lagi.',
        ];
    }
}
