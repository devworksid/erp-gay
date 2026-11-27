<?php

namespace App\Http\Requests\Master;

use App\Models\AsmAreaRotation;

/**
 * Ubah rotasi. Aturan mengikuti status rotasi:
 * - Terjadwal : semua field.
 * - Berjalan  : hanya tanggal selesai & catatan (field lain diabaikan).
 * - Selesai   : tidak divalidasi di sini; controller/service menolak perubahan.
 */
class UpdateAsmRotationRequest extends AsmRotationFormRequest
{
    private function rotation(): ?AsmAreaRotation
    {
        $rotation = $this->route('rotation');

        return $rotation instanceof AsmAreaRotation ? $rotation : null;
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
