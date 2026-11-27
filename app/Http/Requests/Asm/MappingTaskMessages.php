<?php

namespace App\Http\Requests\Asm;

/**
 * Pesan validasi bersama form Mapping Task (bahasa Indonesia).
 */
final class MappingTaskMessages
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'task_date.required' => 'Tanggal task wajib diisi.',
            'task_date.date_format' => 'Format tanggal task tidak valid.',
            'task_date.after_or_equal' => 'Tanggal task minimal hari ini.',
            'sales_id.required' => 'Pilih sales.',
            'sales_id.integer' => 'Sales tidak valid.',
            'sales_id.exists' => 'Sales harus sales milik Anda yang aktif dan sudah disetujui.',
            'outlet_ids.required' => 'Pilih minimal satu outlet.',
            'outlet_ids.array' => 'Pilihan outlet tidak valid.',
            'outlet_ids.min' => 'Pilih minimal satu outlet.',
            'outlet_ids.max' => 'Maksimal 200 outlet sekali simpan.',
            'outlet_ids.*.integer' => 'Pilihan outlet tidak valid.',
            'outlet_ids.*.distinct' => 'Ada outlet yang dipilih dua kali.',
            'outlet_id.required' => 'Pilih outlet.',
            'outlet_id.integer' => 'Outlet tidak valid.',
            'sequence.integer' => 'Urutan harus berupa angka.',
            'sequence.min' => 'Urutan minimal 1.',
            'sequence.max' => 'Urutan maksimal 999.',
            'notes.string' => 'Catatan tidak valid.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
            'cancelled_reason.required' => 'Alasan pembatalan wajib diisi.',
            'cancelled_reason.string' => 'Alasan pembatalan tidak valid.',
            'cancelled_reason.max' => 'Alasan pembatalan maksimal 255 karakter.',
            'from.required' => 'Tanggal asal wajib diisi.',
            'from.date_format' => 'Format tanggal asal tidak valid.',
            'to.required' => 'Tanggal tujuan wajib diisi.',
            'to.date_format' => 'Format tanggal tujuan tidak valid.',
            'to.after_or_equal' => 'Tanggal tujuan minimal hari ini.',
            'to.different' => 'Tanggal tujuan tidak boleh sama dengan tanggal asal.',
            'sales_ids.required' => 'Pilih minimal satu sales.',
            'sales_ids.array' => 'Pilihan sales tidak valid.',
            'sales_ids.min' => 'Pilih minimal satu sales.',
            'sales_ids.*.integer' => 'Pilihan sales tidak valid.',
            'sales_ids.*.distinct' => 'Ada sales yang dipilih dua kali.',
            'date.required' => 'Tanggal wajib diisi.',
            'date.date_format' => 'Format tanggal tidak valid.',
            'ids.required' => 'Urutan task wajib diisi.',
            'ids.array' => 'Urutan task tidak valid.',
            'ids.*.integer' => 'Urutan task tidak valid.',
        ];
    }
}
