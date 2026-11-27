<?php

namespace App\Services;

use App\Enums\DailyTaskStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ringkasan & pengelompokan halaman "Daily Task per Area" (master, read-only).
 *
 * Semua hitungan di sini (bukan di Blade). Query: 1x task (+ eager load area, outlet,
 * sales, kunjungan tertaut), 1x rotasi ASM per area pada tanggal itu, 1x area aktif tanpa task.
 */
class DailyTaskSummaryService
{
    /**
     * Filter tervalidasi dari query string.
     *
     * @param  array<string, mixed>  $query
     * @return array{date: string, area: string, asm: string, sales: string, status: string}
     */
    public function filters(array $query): array
    {
        $date = (string) ($query['date'] ?? '');
        $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        $id = fn (string $key) => ctype_digit((string) ($query[$key] ?? '')) ? (string) $query[$key] : '';
        $status = (string) ($query['status'] ?? '');

        return [
            'date'   => $valid ? $date : DailyTask::today(),
            'area'   => $id('area'),
            'asm'    => $id('asm'),
            'sales'  => $id('sales'),
            'status' => in_array($status, DailyTaskStatus::values(), true) ? $status : '',
        ];
    }

    /**
     * Pilihan filter. Sales: jika area dipilih, hanya sales di area itu (area akun atau
     * punya task di area itu pada tanggal terpilih).
     *
     * @param  array{date: string, area: string}  $filters
     * @return array{areas: Collection, asms: Collection, sales: Collection}
     */
    public function options(array $filters): array
    {
        return [
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'asms'  => User::where('role', User::ROLE_ASM)->orderBy('name')->get(['id', 'name']),
            'sales' => User::where('role', User::ROLE_SALES)
                ->when($filters['area'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('area_id', $filters['area'])
                    ->orWhereHas('dailyTasks', fn (Builder $t) => $t->onDate($filters['date'])->inArea($filters['area']))))
                ->orderBy('name')
                ->get(['id', 'name', 'username']),
        ];
    }

    /**
     * @param  array{date: string, area: string, asm: string, sales: string, status: string}  $filters
     * @return array<string, mixed>
     */
    public function summarize(array $filters): array
    {
        $date = $filters['date'];

        $tasks = DailyTask::query()
            ->onDate($date)
            ->when($filters['area'] !== '', fn (Builder $q) => $q->inArea($filters['area']))
            ->when($filters['asm'] !== '', fn (Builder $q) => $q->forAsm($filters['asm']))
            ->when($filters['sales'] !== '', fn (Builder $q) => $q->forSales($filters['sales']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->effectiveStatus($filters['status']))
            ->with([
                'area:id,name',
                'outlet:id,code,name,order_status',
                'sales:id,name,username',
                Visit::SUMMARY_COLUMNS,
            ])
            ->get();

        // Urut: area (nama), sales (nama), urutan kunjungan (kosong di akhir), id.
        $tasks = $tasks->sortBy([
            fn (DailyTask $a, DailyTask $b) => strcasecmp((string) $a->area?->name, (string) $b->area?->name),
            fn (DailyTask $a, DailyTask $b) => strcasecmp((string) $a->sales?->name, (string) $b->sales?->name),
            fn (DailyTask $a, DailyTask $b) => ($a->sequence ?? PHP_INT_MAX) <=> ($b->sequence ?? PHP_INT_MAX),
            fn (DailyTask $a, DailyTask $b) => $a->id <=> $b->id,
        ])->values();

        $asmByArea = $this->asmNamesByArea($tasks->pluck('area_id')->unique()->all(), $date);

        $groups = $tasks->groupBy('area_id')->map(function ($areaTasks, $areaId) use ($asmByArea) {
            $total = $areaTasks->count();
            $done = $areaTasks->filter(fn (DailyTask $t) => $t->effective_status === DailyTaskStatus::Selesai)->count();

            return [
                'area'    => $areaTasks->first()->area,
                'asm'     => $asmByArea[$areaId] ?? null,
                'tasks'   => $areaTasks->values(),
                'total'   => $total,
                'done'    => $done,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
            ];
        })->values();

        $count = fn (DailyTaskStatus ...$statuses) => $tasks
            ->filter(fn (DailyTask $t) => in_array($t->effective_status, $statuses, true))->count();
        $total = $tasks->count();
        $done = $count(DailyTaskStatus::Selesai);

        $day = CarbonImmutable::parse($date)->locale('id');

        return [
            'date'       => $date,
            'dateLabel'  => $day->isoFormat('dddd, D MMMM YYYY'),
            'isToday'    => $date === DailyTask::today(),
            'prevDate'   => $day->subDay()->toDateString(),
            'nextDate'   => $day->addDay()->toDateString(),
            'groups'     => $groups,
            'taskCount'  => $total,
            'areaCount'  => $groups->count(),
            'stats'      => [
                'total'   => $total,
                'sales'   => $tasks->pluck('sales_id')->unique()->count(),
                'done'    => $done,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
                'pending' => $count(DailyTaskStatus::Dijadwalkan, DailyTaskStatus::Berjalan),
                'missed'  => $count(DailyTaskStatus::Terlewat),
            ],
            // Hanya relevan saat area tidak difilter.
            'areasWithoutTasks' => $filters['area'] === '' ? $this->activeAreasWithoutTasks($date) : [],
        ];
    }

    /**
     * Nama ASM per area dari rotasi yang berjalan pada tanggal itu.
     *
     * @param  list<int>  $areaIds
     * @return array<int, string>
     */
    public function asmNamesByArea(array $areaIds, string $date): array
    {
        if ($areaIds === []) {
            return [];
        }

        return AsmAreaRotation::query()
            ->activeOn($date)
            ->whereIn('area_id', $areaIds)
            ->with('asm:id,name')
            ->orderBy('start_date')
            ->get(['id', 'asm_id', 'area_id', 'start_date', 'end_date'])
            ->filter(fn (AsmAreaRotation $r) => $r->asm !== null)
            ->mapWithKeys(fn (AsmAreaRotation $r) => [$r->area_id => $r->asm->name])
            ->all();
    }

    /**
     * Nama area aktif yang tidak punya task sama sekali pada tanggal itu.
     *
     * @return list<string>
     */
    public function activeAreasWithoutTasks(string $date): array
    {
        return Area::query()
            ->where('is_active', true)
            ->whereDoesntHave('dailyTasks', fn (Builder $q) => $q->onDate($date))
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }
}
