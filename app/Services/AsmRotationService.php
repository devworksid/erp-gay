<?php

namespace App\Services;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis rotasi area ASM. Semua perubahan dalam DB::transaction.
 *
 * - Satu area hanya dipegang SATU ASM pada periode yang sama (periode tidak beririsan).
 * - Satu ASM boleh memegang beberapa area.
 * - Terjadwal: semua field boleh diubah, boleh dihapus.
 * - Berjalan: hanya tanggal selesai & catatan yang boleh diubah, bisa diakhiri.
 * - Selesai: read-only.
 *
 * Pelanggaran aturan dilempar sebagai ValidationException (field: area_id, end_date,
 * atau "rotation" untuk aturan status), jadi form menampilkan pesan di field terkait.
 */
class AsmRotationService
{
    /**
     * @param  array{asm_id: int|string, area_id: int|string, start_date: string, end_date?: ?string, notes?: ?string, end_previous?: bool}  $data
     */
    public function create(array $data, User $by): AsmAreaRotation
    {
        return DB::transaction(function () use ($data, $by) {
            $areaId = (int) $data['area_id'];
            $start = $this->date($data['start_date']);
            $end = $this->date($data['end_date'] ?? null);

            $conflicts = AsmAreaRotation::query()
                ->overlapping($areaId, $start, $end)
                ->with(['asm:id,name', 'area:id,name'])
                ->orderBy('start_date')
                ->lockForUpdate()
                ->get();

            foreach ($conflicts as $conflict) {
                // Rotasi lama hanya bisa "dipotong" jika dimulai sebelum rotasi baru;
                // rotasi yang dimulai pada/sesudah tanggal mulai baru tetap bentrok.
                $canEnd = ! empty($data['end_previous']) && $conflict->start_date->toDateString() < $start;

                if (! $canEnd) {
                    throw ValidationException::withMessages(['area_id' => $this->conflictMessage($conflict)]);
                }

                $conflict->update([
                    'end_date' => CarbonImmutable::parse($start)->subDay()->toDateString(),
                    'ended_by' => $by->id,
                ]);
            }

            return AsmAreaRotation::create([
                'asm_id' => (int) $data['asm_id'],
                'area_id' => $areaId,
                'start_date' => $start,
                'end_date' => $end,
                'notes' => $this->notes($data['notes'] ?? null),
                'created_by' => $by->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AsmAreaRotation $rotation, array $data): AsmAreaRotation
    {
        return DB::transaction(function () use ($rotation, $data) {
            $rotation = AsmAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if ($rotation->isFinished()) {
                throw ValidationException::withMessages(['rotation' => 'Rotasi yang sudah selesai tidak bisa diubah.']);
            }

            $end = $this->date($data['end_date'] ?? null);

            if ($rotation->isRunning()) {
                // Hanya tanggal selesai & catatan; ASM, area, tanggal mulai tetap.
                $values = ['end_date' => $end, 'notes' => $this->notes($data['notes'] ?? null)];
                $areaId = $rotation->area_id;
                $start = $rotation->start_date->toDateString();

                if ($end !== null && $end < $start) {
                    throw ValidationException::withMessages([
                        'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.AsmAreaRotation::formatDate($rotation->start_date).').',
                    ]);
                }
            } else {
                $areaId = (int) $data['area_id'];
                $start = $this->date($data['start_date']);
                $values = [
                    'asm_id' => (int) $data['asm_id'],
                    'area_id' => $areaId,
                    'start_date' => $start,
                    'end_date' => $end,
                    'notes' => $this->notes($data['notes'] ?? null),
                ];
            }

            $conflict = AsmAreaRotation::query()
                ->overlapping($areaId, $start, $end, $rotation->id)
                ->with(['asm:id,name', 'area:id,name'])
                ->orderBy('start_date')
                ->first();

            if ($conflict) {
                throw ValidationException::withMessages([
                    $rotation->isRunning() ? 'end_date' : 'area_id' => $this->conflictMessage($conflict),
                ]);
            }

            $rotation->update($values);

            return $rotation;
        });
    }

    /**
     * Akhiri rotasi berjalan. Tanggal selesai default hari ini; tidak boleh sebelum
     * tanggal mulai dan tidak boleh setelah hari ini.
     */
    public function end(AsmAreaRotation $rotation, ?string $endDate, User $by): AsmAreaRotation
    {
        return DB::transaction(function () use ($rotation, $endDate, $by) {
            $rotation = AsmAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if (! $rotation->isRunning()) {
                throw ValidationException::withMessages(['rotation' => 'Hanya rotasi yang sedang berjalan yang bisa diakhiri.']);
            }

            $today = AsmAreaRotation::today();
            $end = $this->date($endDate) ?? $today;

            if ($end < $rotation->start_date->toDateString()) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.AsmAreaRotation::formatDate($rotation->start_date).').',
                ]);
            }

            if ($end > $today) {
                throw ValidationException::withMessages(['end_date' => 'Tanggal selesai tidak boleh setelah hari ini.']);
            }

            $rotation->update(['end_date' => $end, 'ended_by' => $by->id]);

            return $rotation;
        });
    }

    /**
     * Hapus rotasi (hanya yang masih terjadwal).
     */
    public function delete(AsmAreaRotation $rotation): void
    {
        DB::transaction(function () use ($rotation) {
            $rotation = AsmAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if (! $rotation->isScheduled()) {
                throw ValidationException::withMessages(['rotation' => 'Hanya rotasi terjadwal yang bisa dihapus.']);
            }

            $rotation->delete();
        });
    }

    /**
     * "Area {nama} masih dipegang {nama ASM} sampai {tanggal/'sekarang'}."
     */
    public function conflictMessage(AsmAreaRotation $conflict): string
    {
        $area = $conflict->area?->name ?? Area::query()->whereKey($conflict->area_id)->value('name');
        $until = $conflict->end_date ? AsmAreaRotation::formatDate($conflict->end_date) : 'sekarang';

        return "Area {$area} masih dipegang {$conflict->asm?->name} sampai {$until}.";
    }

    private function date(mixed $value): ?string
    {
        return blank($value) ? null : CarbonImmutable::parse((string) $value)->toDateString();
    }

    private function notes(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
