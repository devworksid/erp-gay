<?php

namespace App\Services;

use App\Models\Area;
use App\Models\SalesAreaRotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis rotasi area Sales (diatur ASM). Semua perubahan dalam DB::transaction.
 * Mengikuti AsmRotationService, dengan kunci bentrok per SALES (bukan per area):
 *
 * - Satu sales hanya satu area pada periode yang sama; satu area boleh banyak sales.
 * - Terjadwal: semua field boleh diubah, boleh dihapus.
 * - Berjalan: hanya tanggal selesai & catatan yang boleh diubah, bisa diakhiri.
 * - Selesai: read-only.
 *
 * Kepemilikan (sales milik ASM, area milik ASM) dicek di Form Request & route binding.
 * Pelanggaran aturan dilempar sebagai ValidationException (field: sales_id, end_date,
 * atau "rotation" untuk aturan status).
 */
class SalesRotationService
{
    /**
     * @param  array{sales_id: int|string, area_id: int|string, start_date: string, end_date?: ?string, notes?: ?string, end_previous?: bool}  $data
     */
    public function create(array $data, User $by): SalesAreaRotation
    {
        return DB::transaction(function () use ($data, $by) {
            $salesId = (int) $data['sales_id'];
            $start = $this->date($data['start_date']);
            $end = $this->date($data['end_date'] ?? null);

            $conflicts = SalesAreaRotation::query()
                ->overlappingForSales($salesId, $start, $end)
                ->with(['sales:id,name,deleted_at', 'area:id,name'])
                ->orderBy('start_date')
                ->lockForUpdate()
                ->get();

            foreach ($conflicts as $conflict) {
                // Rotasi lama hanya bisa "dipotong" jika dimulai sebelum rotasi baru.
                $canEnd = ! empty($data['end_previous']) && $conflict->start_date->toDateString() < $start;

                if (! $canEnd) {
                    throw ValidationException::withMessages(['sales_id' => $this->conflictMessage($conflict)]);
                }

                $conflict->update([
                    'end_date' => CarbonImmutable::parse($start)->subDay()->toDateString(),
                    'ended_by' => $by->id,
                ]);
            }

            return SalesAreaRotation::create([
                'sales_id' => $salesId,
                'area_id' => (int) $data['area_id'],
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
    public function update(SalesAreaRotation $rotation, array $data): SalesAreaRotation
    {
        return DB::transaction(function () use ($rotation, $data) {
            $rotation = SalesAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if ($rotation->isFinished()) {
                throw ValidationException::withMessages(['rotation' => 'Rotasi yang sudah selesai tidak bisa diubah.']);
            }

            $end = $this->date($data['end_date'] ?? null);

            if ($rotation->isRunning()) {
                // Hanya tanggal selesai & catatan; sales, area, tanggal mulai tetap.
                $values = ['end_date' => $end, 'notes' => $this->notes($data['notes'] ?? null)];
                $salesId = $rotation->sales_id;
                $start = $rotation->start_date->toDateString();

                if ($end !== null && $end < $start) {
                    throw ValidationException::withMessages([
                        'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.SalesAreaRotation::formatDate($rotation->start_date).').',
                    ]);
                }
            } else {
                $salesId = (int) $data['sales_id'];
                $start = $this->date($data['start_date']);
                $values = [
                    'sales_id' => $salesId,
                    'area_id' => (int) $data['area_id'],
                    'start_date' => $start,
                    'end_date' => $end,
                    'notes' => $this->notes($data['notes'] ?? null),
                ];
            }

            $conflict = SalesAreaRotation::query()
                ->overlappingForSales($salesId, $start, $end, $rotation->id)
                ->with(['sales:id,name,deleted_at', 'area:id,name'])
                ->orderBy('start_date')
                ->first();

            if ($conflict) {
                throw ValidationException::withMessages([
                    $rotation->isRunning() ? 'end_date' : 'sales_id' => $this->conflictMessage($conflict),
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
    public function end(SalesAreaRotation $rotation, ?string $endDate, User $by): SalesAreaRotation
    {
        return DB::transaction(function () use ($rotation, $endDate, $by) {
            $rotation = SalesAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if (! $rotation->isRunning()) {
                throw ValidationException::withMessages(['rotation' => 'Hanya rotasi yang sedang berjalan yang bisa diakhiri.']);
            }

            $today = SalesAreaRotation::today();
            $end = $this->date($endDate) ?? $today;

            if ($end < $rotation->start_date->toDateString()) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.SalesAreaRotation::formatDate($rotation->start_date).').',
                ]);
            }

            if ($end > $today) {
                throw ValidationException::withMessages(['end_date' => 'Tanggal selesai tidak boleh setelah hari ini.']);
            }

            $rotation->update(['end_date' => $end, 'ended_by' => $by->id]);

            return $rotation;
        });
    }

    /** Hapus rotasi (hanya yang masih terjadwal). */
    public function delete(SalesAreaRotation $rotation): void
    {
        DB::transaction(function () use ($rotation) {
            $rotation = SalesAreaRotation::query()->lockForUpdate()->findOrFail($rotation->id);

            if (! $rotation->isScheduled()) {
                throw ValidationException::withMessages(['rotation' => 'Hanya rotasi terjadwal yang bisa dihapus.']);
            }

            $rotation->delete();
        });
    }

    /** "{nama sales} masih bertugas di {area} sampai {tanggal/'sekarang'}." */
    public function conflictMessage(SalesAreaRotation $conflict): string
    {
        $area = $conflict->area?->name ?? Area::query()->whereKey($conflict->area_id)->value('name');
        $until = $conflict->end_date ? SalesAreaRotation::formatDate($conflict->end_date) : 'sekarang';

        return "{$conflict->sales?->name} masih bertugas di {$area} sampai {$until}.";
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
