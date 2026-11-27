<?php

namespace App\Services;

use App\Enums\DailyTaskStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\SalesAreaRotation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis Mapping Task (ASM membuat & mengatur task kunjungan harian sales miliknya).
 * Semua perubahan dalam DB::transaction. Pelanggaran aturan -> ValidationException.
 *
 * - Sales: milik ASM (users.asm_id), aktif, approved, tidak terhapus.
 * - Outlet: aktif, di AREA SALES PADA TANGGAL TASK (rotasi sales yang berjalan di tanggal itu;
 *   tanpa rotasi -> area tugas users.area_id). Area itu juga harus area ASM pada tanggal itu
 *   (rotasi ASM yang berjalan di tanggal itu).
 * - Tanggal task >= hari ini (WIB).
 * - Unik (tanggal, sales, outlet): saat membuat, duplikat dilewati (bukan error).
 * - Ubah & batalkan: hanya dijadwalkan dengan tanggal >= hari ini.
 * - Hapus permanen: hanya dijadwalkan dengan tanggal > hari ini (task hari ini cukup dibatalkan).
 * - Berjalan, selesai, terlewat, dibatalkan: read-only.
 */
class TaskMappingService
{
    public const SKIP_DUPLICATE = 'sudah ada';

    public const SKIP_INACTIVE = 'outlet nonaktif';

    public const SKIP_MOVED = 'pindah area';

    public const SKIP_SALES = 'sales tidak aktif';

    // ------------------------------------------------------------------
    // Aturan bersama (dipakai controller & view)
    // ------------------------------------------------------------------

    /** Task bisa diubah / dibatalkan: dijadwalkan dan tanggal >= hari ini. */
    public static function canEdit(DailyTask $task): bool
    {
        return $task->status === DailyTaskStatus::Dijadwalkan
            && $task->task_date->toDateString() >= DailyTask::today();
    }

    public static function canCancel(DailyTask $task): bool
    {
        return self::canEdit($task);
    }

    /** Hapus permanen: dijadwalkan dan tanggal > hari ini (besok dan seterusnya). */
    public static function canDelete(DailyTask $task): bool
    {
        return $task->status === DailyTaskStatus::Dijadwalkan
            && $task->task_date->toDateString() > DailyTask::today();
    }

    /**
     * Sales operasional milik ASM (urut nama).
     *
     * @return Collection<int, User>
     */
    public function salesOf(User $asm): Collection
    {
        return User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'area_id']);
    }

    public function ownsSales(User $asm, User|int $sales): bool
    {
        $id = $sales instanceof User ? $sales->id : $sales;

        return $this->salesOf($asm)->contains('id', $id);
    }

    /**
     * ID area milik ASM pada tanggal tertentu (rotasi ASM yang berjalan di tanggal itu).
     *
     * @return list<int>
     */
    public function asmAreaIdsOn(User $asm, string $date): array
    {
        return AsmAreaRotation::query()
            ->activeOn($date)
            ->where('asm_id', $asm->id)
            ->pluck('area_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * ID area tiap sales pada tanggal tertentu: rotasi yang berjalan di tanggal itu (bila lebih
     * dari satu, yang mulainya paling akhir); tanpa rotasi -> area tugas (users.area_id).
     *
     * @param  iterable<User>  $sales
     * @return array<int, int|null> sales_id => area_id
     */
    public function salesAreaIdsOn(iterable $sales, string $date): array
    {
        $sales = collect($sales);
        if ($sales->isEmpty()) {
            return [];
        }

        $rotations = SalesAreaRotation::query()
            ->activeOn($date)
            ->whereIn('sales_id', $sales->pluck('id'))
            ->orderBy('start_date')
            ->orderBy('id')
            ->get(['id', 'sales_id', 'area_id', 'start_date'])
            ->keyBy('sales_id'); // yang terakhir (mulai paling akhir) menang

        return $sales->mapWithKeys(fn (User $s) => [
            $s->id => $rotations->has($s->id) ? (int) $rotations[$s->id]->area_id : ($s->area_id ? (int) $s->area_id : null),
        ])->all();
    }

    public function salesAreaOn(User $sales, string $date): ?Area
    {
        $areaId = $this->salesAreaIdsOn([$sales], $date)[$sales->id] ?? null;

        return $areaId ? Area::find($areaId) : null;
    }

    /**
     * Area sales pada tanggal itu, hanya bila juga area milik ASM pada tanggal itu.
     */
    public function assignableAreaId(User $asm, User $sales, string $date): ?int
    {
        $areaId = $this->salesAreaIdsOn([$sales], $date)[$sales->id] ?? null;

        return $areaId !== null && in_array($areaId, $this->asmAreaIdsOn($asm, $date), true) ? $areaId : null;
    }

    /** Outlet yang boleh ditugaskan: aktif, tidak terhapus, di area tersebut. */
    public function assignableOutlets(int $areaId): Builder
    {
        return Outlet::query()->active()->inArea($areaId);
    }

    /** Urutan terakhir sales di tanggal itu (0 bila belum ada task). */
    public function lastSequence(int $salesId, string $date): int
    {
        return (int) DailyTask::query()->forSales($salesId)->onDate($date)->max('sequence');
    }

    // ------------------------------------------------------------------
    // Buat
    // ------------------------------------------------------------------

    /**
     * Buat task untuk banyak outlet sekaligus. Duplikat (sudah ada task sales itu untuk
     * outlet yang sama di tanggal itu) dilewati.
     *
     * @param  array<int, int|string>  $outletIds
     * @return array{created: int, skipped: int}
     */
    public function createMany(User $asm, User $sales, Carbon $date, array $outletIds, ?string $notes): array
    {
        $day = $date->toDateString();

        return DB::transaction(function () use ($asm, $sales, $day, $outletIds, $notes) {
            $this->ensureSales($asm, $sales, 'sales_id');
            $this->ensureDate($day, 'task_date');

            $areaId = $this->assignableAreaId($asm, $sales, $day);
            if ($areaId === null) {
                throw ValidationException::withMessages([
                    'sales_id' => 'Area sales pada tanggal itu tidak termasuk area Anda, atau sales belum punya area.',
                ]);
            }

            $ids = collect($outletIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
            if ($ids->isEmpty()) {
                throw ValidationException::withMessages(['outlet_ids' => 'Pilih minimal satu outlet.']);
            }

            $valid = $this->assignableOutlets($areaId)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id);
            if ($valid->count() !== $ids->count()) {
                throw ValidationException::withMessages([
                    'outlet_ids' => 'Ada outlet yang tidak aktif atau di luar area sales pada tanggal itu.',
                ]);
            }

            // Kunci baris sales-tanggal supaya urutan tidak bentrok dengan permintaan lain.
            $existing = DailyTask::query()->forSales($sales->id)->onDate($day)->lockForUpdate()->get(['id', 'outlet_id', 'sequence']);
            $taken = $existing->pluck('outlet_id')->map(fn ($id) => (int) $id)->all();
            $sequence = (int) $existing->max('sequence');

            $created = 0;
            foreach ($ids as $outletId) {
                if (in_array($outletId, $taken, true)) {
                    continue;
                }

                DailyTask::create([
                    'task_date' => $day,
                    'area_id' => $areaId,
                    'outlet_id' => $outletId,
                    'sales_id' => $sales->id,
                    'asm_id' => $asm->id,
                    'sequence' => ++$sequence,
                    'status' => DailyTaskStatus::Dijadwalkan,
                    'notes' => $this->notes($notes),
                    'created_by' => $asm->id,
                ]);
                $taken[] = $outletId;
                $created++;
            }

            return ['created' => $created, 'skipped' => $ids->count() - $created];
        });
    }

    // ------------------------------------------------------------------
    // Salin jadwal
    // ------------------------------------------------------------------

    /**
     * Pratinjau / pelaksanaan salin jadwal. Task dibatalkan tidak ikut disalin.
     *
     * @param  list<int>  $salesIds
     * @return array{created: int, skipped: int, perSales: array<int, array{name: string, source: int, valid: int, skipped: list<array{outlet: string, reason: string}>}>}
     */
    public function copyFromDate(User $asm, Carbon $from, Carbon $to, array $salesIds): array
    {
        return DB::transaction(fn () => $this->copy($asm, $from->toDateString(), $to->toDateString(), $salesIds, true));
    }

    /**
     * Sama dengan copyFromDate() tanpa menyimpan apa pun (untuk pratinjau).
     *
     * @param  list<int>  $salesIds
     */
    public function previewCopy(User $asm, string $from, string $to, array $salesIds): array
    {
        return $this->copy($asm, $from, $to, $salesIds, false);
    }

    /**
     * @param  list<int>  $salesIds
     */
    private function copy(User $asm, string $from, string $to, array $salesIds, bool $write): array
    {
        if ($write) {
            $this->ensureDate($to, 'to');
            if ($from === $to) {
                throw ValidationException::withMessages(['to' => 'Tanggal tujuan tidak boleh sama dengan tanggal asal.']);
            }
        }

        $sales = $this->salesOf($asm)->whereIn('id', array_map('intval', $salesIds))->values();
        $salesAreas = $this->salesAreaIdsOn($sales, $to);
        $asmAreas = $this->asmAreaIdsOn($asm, $to);

        $source = DailyTask::query()
            ->forAsm($asm->id)
            ->onDate($from)
            ->whereIn('sales_id', $sales->pluck('id'))
            ->where('status', '!=', DailyTaskStatus::Dibatalkan->value)
            ->with('outlet:id,code,name,area_id,is_active,deleted_at')
            ->orderByRaw('sequence IS NULL')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get()
            ->groupBy('sales_id');

        $existing = DailyTask::query()
            ->onDate($to)
            ->whereIn('sales_id', $sales->pluck('id'))
            ->when($write, fn (Builder $q) => $q->lockForUpdate())
            ->get(['id', 'sales_id', 'outlet_id', 'sequence'])
            ->groupBy('sales_id');

        $result = ['created' => 0, 'skipped' => 0, 'perSales' => []];

        foreach ($sales as $s) {
            $tasks = $source->get($s->id, collect());
            $areaId = $salesAreas[$s->id] ?? null;
            $areaOk = $areaId !== null && in_array($areaId, $asmAreas, true);
            $taken = $existing->get($s->id, collect())->pluck('outlet_id')->map(fn ($id) => (int) $id)->all();
            $sequence = (int) $existing->get($s->id, collect())->max('sequence');

            $row = ['name' => $s->name, 'source' => $tasks->count(), 'valid' => 0, 'skipped' => []];

            foreach ($tasks as $task) {
                $outlet = $task->outlet;
                $reason = match (true) {
                    $outlet === null || $outlet->trashed() || ! $outlet->is_active => self::SKIP_INACTIVE,
                    ! $areaOk || (int) $outlet->area_id !== $areaId => self::SKIP_MOVED,
                    in_array((int) $task->outlet_id, $taken, true) => self::SKIP_DUPLICATE,
                    default => null,
                };

                if ($reason !== null) {
                    $row['skipped'][] = ['outlet' => trim(($outlet?->code ?? '').' '.($outlet?->name ?? '-')), 'reason' => $reason];

                    continue;
                }

                if ($write) {
                    DailyTask::create([
                        'task_date' => $to,
                        'area_id' => $areaId,
                        'outlet_id' => $task->outlet_id,
                        'sales_id' => $s->id,
                        'asm_id' => $asm->id,
                        'sequence' => ++$sequence,
                        'status' => DailyTaskStatus::Dijadwalkan,
                        'notes' => $task->notes,
                        'created_by' => $asm->id,
                    ]);
                }
                $taken[] = (int) $task->outlet_id;
                $row['valid']++;
            }

            $result['created'] += $row['valid'];
            $result['skipped'] += count($row['skipped']);
            $result['perSales'][$s->id] = $row;
        }

        return $result;
    }

    // ------------------------------------------------------------------
    // Ubah, batalkan, hapus, urutkan
    // ------------------------------------------------------------------

    /**
     * Ubah urutan, catatan, outlet, dan/atau tanggal (hanya task yang masih bisa diubah).
     * Pindah tanggal tanpa mengubah urutan -> ditaruh di urutan terakhir tanggal tujuan.
     *
     * @param  array{task_date: string, outlet_id: int|string, sequence?: int|string|null, notes?: ?string}  $data
     */
    public function update(User $asm, DailyTask $task, array $data): DailyTask
    {
        return DB::transaction(function () use ($asm, $task, $data) {
            $task = DailyTask::query()->lockForUpdate()->findOrFail($task->id);
            $this->ensureEditable($task, 'Hanya task dijadwalkan (hari ini atau nanti) yang bisa diubah.');

            $sales = User::query()->find($task->sales_id);
            if ($sales === null) {
                throw ValidationException::withMessages(['task' => 'Sales task ini sudah tidak aktif.']);
            }
            $this->ensureSales($asm, $sales, 'task');

            $date = Carbon::parse($data['task_date'])->toDateString();
            $this->ensureDate($date, 'task_date');
            $outletId = (int) $data['outlet_id'];

            $areaId = $this->assignableAreaId($asm, $sales, $date);
            if ($areaId === null) {
                throw ValidationException::withMessages([
                    'task_date' => 'Pada tanggal itu sales tidak bertugas di area Anda.',
                ]);
            }

            if (! $this->assignableOutlets($areaId)->whereKey($outletId)->exists()) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Outlet harus aktif dan berada di area sales pada tanggal itu.',
                ]);
            }

            $duplicate = DailyTask::query()->forSales($sales->id)->onDate($date)
                ->where('outlet_id', $outletId)->whereKeyNot($task->id)->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Sales sudah punya task untuk outlet ini di tanggal tersebut.',
                ]);
            }

            $dateChanged = $date !== $task->task_date->toDateString();
            $input = filled($data['sequence'] ?? null) ? (int) $data['sequence'] : null;
            $sequence = $dateChanged && ($input === null || $input === (int) $task->sequence)
                ? $this->lastSequence($sales->id, $date) + 1
                : ($input ?? $task->sequence);

            $task->update([
                'task_date' => $date,
                'outlet_id' => $outletId,
                'area_id' => $areaId,
                'sequence' => $sequence,
                'notes' => $this->notes($data['notes'] ?? null),
            ]);

            return $task;
        });
    }

    public function cancel(DailyTask $task, string $reason): DailyTask
    {
        return DB::transaction(function () use ($task, $reason) {
            $task = DailyTask::query()->lockForUpdate()->findOrFail($task->id);
            $this->ensureEditable($task, 'Hanya task dijadwalkan (hari ini atau nanti) yang bisa dibatalkan.');

            $reason = trim($reason);
            if ($reason === '') {
                throw ValidationException::withMessages(['cancelled_reason' => 'Alasan pembatalan wajib diisi.']);
            }

            $task->update(['status' => DailyTaskStatus::Dibatalkan, 'cancelled_reason' => $reason]);

            return $task;
        });
    }

    public function delete(DailyTask $task): void
    {
        DB::transaction(function () use ($task) {
            $task = DailyTask::query()->lockForUpdate()->findOrFail($task->id);

            if (! self::canDelete($task)) {
                throw ValidationException::withMessages([
                    'task' => 'Hanya task dijadwalkan untuk besok dan seterusnya yang bisa dihapus. Task hari ini cukup dibatalkan.',
                ]);
            }

            $task->delete();
        });
    }

    /**
     * Ubah urutan task yang masih bisa diubah milik satu sales di satu tanggal. $orderedIds harus
     * berisi tepat semua task yang bisa diubah (tidak lebih, tidak kurang). Task lain (berjalan,
     * selesai, dibatalkan) tetap di posisinya; lalu seluruh hari dinomori ulang 1..n.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(User $asm, User $sales, Carbon $date, array $orderedIds): void
    {
        $day = $date->toDateString();

        DB::transaction(function () use ($asm, $sales, $day, $orderedIds) {
            $this->ensureSales($asm, $sales, 'sales_id');
            $this->ensureDate($day, 'date');

            $tasks = DailyTask::query()
                ->forAsm($asm->id)
                ->forSales($sales->id)
                ->onDate($day)
                ->orderByRaw('sequence IS NULL')
                ->orderBy('sequence')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $editable = $tasks->filter(fn (DailyTask $t) => self::canEdit($t));
            $ids = array_map('intval', array_values($orderedIds));

            $expected = $editable->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $given = collect($ids)->sort()->values()->all();
            if ($ids === [] || count(array_unique($ids)) !== count($ids) || $expected !== $given) {
                throw ValidationException::withMessages([
                    'ids' => 'Daftar urutan tidak sesuai dengan task yang bisa diubah. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            // Isi ulang "slot" task yang bisa diubah dengan urutan baru.
            $byId = $editable->keyBy('id');
            $queue = $ids;
            $final = [];
            foreach ($tasks as $t) {
                $final[] = self::canEdit($t) ? $byId[array_shift($queue)] : $t;
            }

            foreach ($final as $index => $task) {
                if ($task->sequence !== $index + 1) {
                    $task->update(['sequence' => $index + 1]);
                }
            }
        });
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    private function ensureSales(User $asm, User $sales, string $field): void
    {
        if (! $this->ownsSales($asm, $sales)) {
            throw ValidationException::withMessages([$field => 'Sales harus sales milik Anda yang aktif dan sudah disetujui.']);
        }
    }

    private function ensureDate(string $date, string $field): void
    {
        if ($date < DailyTask::today()) {
            throw ValidationException::withMessages([$field => 'Tanggal task minimal hari ini.']);
        }
    }

    private function ensureEditable(DailyTask $task, string $message): void
    {
        if (! self::canEdit($task)) {
            throw ValidationException::withMessages(['task' => $message]);
        }
    }

    private function notes(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
