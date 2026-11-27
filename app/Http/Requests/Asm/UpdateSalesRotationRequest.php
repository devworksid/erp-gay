<?php

namespace App\Http\Requests\Asm;

use App\Models\SalesAreaRotation;

/**
 * Ubah rotasi sales. Aturan mengikuti status rotasi:
 * - Terjadwal : semua field.
 * - Berjalan  : hanya tanggal selesai & catatan (field lain diabaikan).
 * - Selesai   : tidak divalidasi di sini; controller/service menolak perubahan.
 */
class UpdateSalesRotationRequest extends SalesRotationFormRequest
{
    private function rotation(): ?SalesAreaRotation
    {
        $rotation = $this->route('salesRotation');

        return $rotation instanceof SalesAreaRotation ? $rotation : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rotation = $this->rotation();

        if ($rotation?->isFinished()) {
            return [];
        }

        if ($rotation?->isRunning()) {
            return [
                'end_date' => ['nullable', 'date', 'after_or_equal:'.$rotation->start_date->toDateString()],
                'notes' => ['nullable', 'string', 'max:500'],
            ];
        }

        return $this->fullRules();
    }
}
