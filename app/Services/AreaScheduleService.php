<?php

namespace App\Services;

use App\Enums\DailyTaskStatus;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Data halaman "Jadwal Area" (ASM, read-only): task pada satu tanggal untuk sales milik ASM
 * (users.asm_id) di area milik ASM (AsmScope, area hari ini). Satu query task dengan eager load
 * sales, outlet, area, kunjungan tertaut (tanpa N+1). Dipakai halaman (data awal) dan endpoint JSON (pembaruan otomatis).
 */
class AreaScheduleService
{
    /**
     * Filter tervalidasi dari query string.
     *
     * @param  array<string, mixed>  $query
     * @param  Collection<int, User>  $salesOptions
     * @return array{date: string, sales: string, status: string}
     */
    public function filters(array $query, Collection $salesOptions): array
    {
        $date = is_string($query['date'] ?? null) ? $query['date'] : '';
        $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        $sales = is_scalar($query['sales'] ?? null) ? (string) $query['sales'] : '';
        $status = is_scalar($query['status'] ?? null) ? (string) $query['status'] : '';

        return [
            'date'   => $valid ? $date : DailyTask::today(),
            'sales'  => ctype_digit($sales) && $salesOptions->contains('id', (int) $sales) ? $sales : '',
            'status' => in_array($status, DailyTaskStatus::values(), true) ? $status : '',
        ];
    }

    /**
     * Sales milik ASM (pilihan filter), termasuk yang nonaktif karena task lamanya tetap tampil.
     *
     * @return Collection<int, User>
     */
    public function salesOptions(User $asm): Collection
    {
        return User::query()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Statistik (tanggal penuh, tanpa filter sales/status) + daftar task ringan (dengan filter).
     *
     * @param  array{date: string, sales: string, status: string}  $filters
     * @return array<string, mixed>
     */
    public function payload(User $asm, array $filters): array
    {
        $date = $filters['date'];
        $today = DailyTask::today();
        $scope = AsmScope::for($asm);

        $all = DailyTask::query()
            ->onDate($date)
            ->whereIn('sales_id', User::withTrashed()->where('role', User::ROLE_SALES)->where('asm_id', $asm->id)->select('id'))
            ->tap(fn ($q) => $scope->applyAreaScope($q, 'daily_tasks.area_id'))
            ->with([
                'sales:id,name,deleted_at',
                'outlet:id,code,name,address,latitude,longitude,deleted_at',
                'area:id,name',
                Visit::SUMMARY_COLUMNS,
            ])
            ->get()
            ->sortBy([
                fn (DailyTask $a, DailyTask $b) => strcasecmp((string) $a->area?->name, (string) $b->area?->name),
                fn (DailyTask $a, DailyTask $b) => strcasecmp((string) $a->sales?->name, (string) $b->sales?->name),
                fn (DailyTask $a, DailyTask $b) => ($a->sequence ?? PHP_INT_MAX) <=> ($b->sequence ?? PHP_INT_MAX),
                fn (DailyTask $a, DailyTask $b) => $a->id <=> $b->id,
            ])
            ->values();

        $filtered = $all
            ->when($filters['sales'] !== '', fn (Collection $c) => $c->where('sales_id', (int) $filters['sales']))
            ->when($filters['status'] !== '', fn (Collection $c) => $c->filter(fn (DailyTask $t) => $t->effective_status->value === $filters['status']))
            ->values();

        $count = fn (DailyTaskStatus $s) => $all->filter(fn (DailyTask $t) => $t->effective_status === $s)->count();
        $time = fn ($dt) => $dt ? CarbonImmutable::instance($dt)->setTimezone(MasterDashboardService::TIMEZONE)->format('H.i') : null;

        return [
            'date'       => $date,
            'is_today'   => $date === $today,
            'is_past'    => $date < $today,
            'updated_at' => CarbonImmutable::now(MasterDashboardService::TIMEZONE)->format('H.i'),
            'stats'      => [
                'total'     => $all->count(),
                'done'      => $count(DailyTaskStatus::Selesai),
                'running'   => $count(DailyTaskStatus::Berjalan),
                'pending'   => $count(DailyTaskStatus::Dijadwalkan),
                'missed'    => $count(DailyTaskStatus::Terlewat),
                'cancelled' => $count(DailyTaskStatus::Dibatalkan),
            ],
            'tasks' => $filtered->map(fn (DailyTask $t) => [
                'id'           => $t->id,
                'status'       => $t->effective_status->value,
                'status_label' => $t->effective_status->label(),
                'sequence'     => $t->sequence,
                'checked_in'   => $time($t->checked_in_at),
                'completed'    => $time($t->completed_at),
                'sales'        => ['id' => $t->sales_id, 'name' => $t->sales?->name],
                'outlet'       => [
                    'id'      => $t->outlet_id,
                    'code'    => $t->outlet?->code,
                    'name'    => $t->outlet?->name,
                    'address' => $t->outlet?->address,
                    'lat'     => $t->outlet?->latitude !== null ? (float) $t->outlet->latitude : null,
                    'lng'     => $t->outlet?->longitude !== null ? (float) $t->outlet->longitude : null,
                ],
                'area' => ['id' => $t->area_id, 'name' => $t->area?->name],
                // Kunjungan tertaut (null bila belum ada / dibatalkan).
                'visit' => $t->visit ? [
                    'id'             => $t->visit->id,
                    'status'         => $t->visit->status->value,
                    'result'         => $t->visit->result?->value,
                    'result_label'   => $t->visit->result?->label(),
                    'result_class'   => $t->visit->result?->textClass(),
                    'check_in'       => Visit::clock($t->visit->check_in_at),
                    'check_out'      => Visit::clock($t->visit->check_out_at),
                    'distance'       => Visit::formatDistance($t->visit->check_in_distance),
                    'outside_radius' => $t->visit->outside_radius,
                    'no_location'    => $t->visit->no_outlet_location,
                    'url'            => route('asm.visits.show', $t->visit),
                ] : null,
            ])->all(),
        ];
    }
}
