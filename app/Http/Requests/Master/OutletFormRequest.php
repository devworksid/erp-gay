<?php

namespace App\Http\Requests\Master;

use App\Enums\OutletOrderStatus;
use App\Enums\OutletType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Aturan bersama form tambah & ubah outlet oleh master.
 * Akses dibatasi oleh middleware route (auth + role:master).
 */
abstract class OutletFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [
            'is_active' => $this->boolean('is_active'),
        ];

        foreach (['name', 'owner_name'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim(preg_replace('/\s+/', ' ', $this->input($field)));
                $data[$field] = $value === '' ? null : $value;
            }
        }

        // No HP: buang spasi, titik, tanda hubung, dan kurung; kosong -> null.
        if ($this->has('phone')) {
            $phone = preg_replace('/[\s.\-()]/', '', (string) $this->input('phone'));
            $data['phone'] = $phone === '' ? null : $phone;
        }

        // Koordinat: koma desimal diterima (mis. "-7,4722"); kosong -> null.
        foreach (['latitude', 'longitude'] as $field) {
            if ($this->has($field)) {
                $value = str_replace(',', '.', trim((string) $this->input($field)));
                $data[$field] = $value === '' ? null : $value;
            }
        }

        foreach (['address', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $data[$field] = $value === '' ? null : $value;
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'         => ['required', 'string', 'max:100'],
            'owner_name'   => ['nullable', 'string', 'max:100'],
            'phone'        => ['nullable', 'string', 'regex:'.User::PHONE_REGEX],
            'type'         => ['required', Rule::in(OutletType::values())],
            'area_id'      => ['required', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'address'      => ['required', 'string', 'max:500'],
            'latitude'     => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude'    => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'order_status' => ['required', Rule::in(OutletOrderStatus::values())],
            'is_active'    => ['boolean'],
            'notes'        => ['nullable', 'string', 'max:500'],
            'photo'        => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'           => 'Nama outlet wajib diisi.',
            'name.string'             => 'Nama outlet tidak valid.',
            'name.max'                => 'Nama outlet maksimal 100 karakter.',
            'owner_name.string'       => 'Nama pemilik tidak valid.',
            'owner_name.max'          => 'Nama pemilik maksimal 100 karakter.',
            'phone.string'            => 'No HP tidak valid.',
            'phone.regex'             => 'No HP harus diawali 08 atau +62 dan terdiri dari 10–15 digit.',
            'type.required'           => 'Pilih tipe outlet.',
            'type.in'                 => 'Tipe outlet tidak valid.',
            'area_id.required'        => 'Pilih area outlet.',
            'area_id.integer'         => 'Area tidak valid.',
            'area_id.exists'          => 'Area harus area yang aktif.',
            'address.required'        => 'Alamat wajib diisi.',
            'address.string'          => 'Alamat tidak valid.',
            'address.max'             => 'Alamat maksimal 500 karakter.',
            'latitude.numeric'        => 'Latitude harus berupa angka.',
            'latitude.between'        => 'Latitude harus di antara -90 dan 90.',
            'latitude.required_with'  => 'Latitude wajib diisi jika longitude diisi.',
            'longitude.numeric'       => 'Longitude harus berupa angka.',
            'longitude.between'       => 'Longitude harus di antara -180 dan 180.',
            'longitude.required_with' => 'Longitude wajib diisi jika latitude diisi.',
            'order_status.required'   => 'Pilih status order.',
            'order_status.in'         => 'Status order tidak valid.',
            'is_active.boolean'       => 'Status aktif tidak valid.',
            'notes.string'            => 'Catatan tidak valid.',
            'notes.max'               => 'Catatan maksimal 500 karakter.',
            'photo.image'             => 'Foto harus berupa gambar.',
            'photo.mimes'             => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photo.max'               => 'Ukuran foto maksimal 2 MB.',
            'photo.uploaded'          => 'Foto gagal diunggah. Ukuran maksimal 2 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name'         => 'nama outlet',
            'owner_name'   => 'nama pemilik',
            'phone'        => 'no HP',
            'type'         => 'tipe',
            'area_id'      => 'area',
            'address'      => 'alamat',
            'order_status' => 'status order',
            'notes'        => 'catatan',
            'photo'        => 'foto',
        ];
    }
}
