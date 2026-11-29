<?php

namespace App\Services;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\LeaveStatus;
use App\Enums\OrderStatus;
use App\Models\ConsignmentDocument;
use App\Models\LeaveRequest;
use App\Models\Order;
use App\Models\User;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Kotak masuk Approval (role ASM): semua dokumen yang menunggu persetujuan ASM
 * di areanya. Hanya status menunggu, hanya jenis yang sudah ada halaman detailnya.
 *
 * Jenis yang ditampilkan:
 *   - 'order'  : Order Sales menunggu verifikasi → asm.order-recap.show
 *   - 'lapor'  : Dokumen Lapor Sales menunggu validasi → asm.report-konsinyasi.show
 *   - 'sales_leave' : Pengajuan Cuti/Sakit/Izin Sales → asm.pengajuan-sales.show
 *
 * Jenis yang BELUM ditampilkan (halaman detail ASM belum ada):
 *   - 'titip'  : Dokumen Titip Sales (ConsignmentDocument type=titip)
 *   - 'retur'  : Dokumen Retur Sales (ConsignmentDocument type=retur)
 *
 * N+1 dihindari: tiap jenis memakai satu query dengan eager load, lalu digabung di PHP.
 * Paginasi manual 20 per halaman.
 */
class AsmApprovalInboxService
{
    public const PER_PAGE = 20;

    public const TYPE_ORDER = 'order';

    public const TYPE_LAPOR = 'lapor';

    public const TYPE_SALES_LEAVE = 'sales_leave';

    /** Label per jenis (urut tampil). */
    public const TYPE_LABELS = [
        self::TYPE_ORDER => 'Order Sales',
        self::TYPE_LAPOR => 'Laporan Konsinyasi',
        self::TYPE_SALES_LEAVE => 'Cuti/Sakit/Izin Sales',
    ];

    /** Cache key prefix untuk hitungan per ASM. */
    private const CACHE_PREFIX = 'asm_approval_count.';

    // -------------------------------------------------------------------------
    // HITUNGAN MENU
    // -------------------------------------------------------------------------

    /**
     * Jumlah total item menunggu untuk ASM ini (dipakai menu sidebar).
     * Di-cache sebentar supaya tidak query setiap render layout.
     */
    public function menuCount(User $asm): int
    {
        $key = self::CACHE_PREFIX.$asm->id;
        $ttl = (int) config('approvals.menu_count_ttl', 60);

        return (int) Cache::remember($key, $ttl, fn () => $this->totalPending($asm));
    }

    public function forgetMenuCount(User $asm): void
    {
        Cache::forget(self::CACHE_PREFIX.$asm->id);
    }

    /**
     * Jumlah total item menunggu (tanpa cache).
     */
    public function totalPending(User $asm): int
    {
        $scope = AsmScope::for($asm);
        $areaIds = $scope->areaIds();

        if ($areaIds === []) {
            return 0;
        }

        return $this->pendingOrderCount($areaIds) + $this->pendingLaporCount($areaIds) + $this->pendingSalesLeaveCount($scope->salesIds());
    }

    // -------------------------------------------------------------------------
    // FILTER
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $query
     * @return array{type: string, sales: int, dari: ?string, sampai: ?string, q: string, page: int}
     */
    public function filters(array $query): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $type = $get('jenis');
        $sales = $get('sales');
        $dari = $get('dari');
        $sampai = $get('sampai');
        $page = $get('page');
        $q = $get('q');

        return [
            'type' => array_key_exists($type, self::TYPE_LABELS) ? $type : '',
            'sales' => ctype_digit($sales) ? (int) $sales : 0,
            'dari' => $this->validDate($dari),
            'sampai' => $this->validDate($sampai),
            'q' => mb_substr($q, 0, 100),
            'page' => ctype_digit($page) && (int) $page > 0 ? (int) $page : 1,
        ];
    }

    // -------------------------------------------------------------------------
    // DAFTAR (PAGINASI MANUAL)
    // -------------------------------------------------------------------------

    /**
     * Gabungan semua item menunggu, urutkan terlama dulu, paginasi manual.
     *
     * @param  array{type: string, sales: int, dari: ?string, sampai: ?string, q: string, page: int}  $filters
     * @param  list<int>  $areaIds
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(array $filters, array $areaIds, ?string $path = null): LengthAwarePaginator
    {
        if ($areaIds === []) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE, 1, [
                'path' => $path ?? LengthAwarePaginator::resolveCurrentPath(),
            ]);
        }

        $types = $filters['type'] !== '' ? [$filters['type']] : array_keys(self::TYPE_LABELS);
        $items = collect();

        foreach ($types as $type) {
            $items = $items->concat($this->fetchItems($type, $areaIds, $filters));
        }

        // Urutkan terlama dulu (ascending submitted_at)
        $items = $items->sortBy(fn (array $item) => $item['submitted_at']->getTimestamp())->values();

        $total = $items->count();
        $page = $filters['page'];
        $paged = $items->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values();

        return new LengthAwarePaginator($paged, $total, self::PER_PAGE, $page, [
            'path' => $path ?? LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Hitungan per jenis untuk kartu ringkasan.
     *
     * @param  list<int>  $areaIds
     * @return array<string, int>
     */
    public function countsByType(array $areaIds): array
    {
        if ($areaIds === []) {
            return array_fill_keys(array_keys(self::TYPE_LABELS), 0);
        }

        $scope = AsmScope::for(\request()->user());
        $salesIds = $scope->salesIds();

        return [
            self::TYPE_ORDER => $this->pendingOrderCount($areaIds),
            self::TYPE_LAPOR => $this->pendingLaporCount($areaIds),
            self::TYPE_SALES_LEAVE => $this->pendingSalesLeaveCount($salesIds),
        ];
    }

    // -------------------------------------------------------------------------
    // FETCH PER JENIS
    // -------------------------------------------------------------------------

    /**
     * Ambil semua item menunggu untuk satu jenis, sudah dikonversi ke array seragam.
     *
     * @param  list<int>  $areaIds
     * @param  array{type: string, sales: int, dari: ?string, sampai: ?string, q: string, page: int}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchItems(string $type, array $areaIds, array $filters): Collection
    {
        $scope = AsmScope::for(\request()->user());
        $salesIds = $scope->salesIds();

        return match ($type) {
            self::TYPE_ORDER => $this->fetchOrders($areaIds, $filters),
            self::TYPE_LAPOR => $this->fetchLapor($areaIds, $filters),
            self::TYPE_SALES_LEAVE => $this->fetchSalesLeave($salesIds, $filters),
            default => collect(),
        };
    }

    /**
     * Order Sales menunggu verifikasi.
     *
     * @param  list<int>  $areaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchOrders(array $areaIds, array $filters): Collection
    {
        $query = Order::query()
            ->forArea($areaIds)
            ->where('status', OrderStatus::MenungguVerifikasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->with('outlet:id,code,name', 'creator:id,name')
            ->orderBy('order_date')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->createdBy($filters['sales']);
        }

        if ($filters['dari'] !== null) {
            $query->where('order_date', '>=', $filters['dari']);
        }

        if ($filters['sampai'] !== null) {
            $query->where('order_date', '<=', $filters['sampai']);
        }

        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }

        return $query->get()->map(fn (Order $o) => [
            'id' => $o->id,
            'type' => self::TYPE_ORDER,
            'type_label' => self::TYPE_LABELS[self::TYPE_ORDER],
            'number' => $o->number,
            'submitter' => $o->creator?->name ?? '-',
            'outlet' => $o->outlet?->name ?? '-',
            'outlet_code' => $o->outlet?->code ?? '',
            'submitted_at' => CarbonImmutable::parse($o->created_at)->setTimezone('Asia/Jakarta'),
            'value' => (int) $o->total,
            'detail_url' => route('asm.order-recap.show', $o->id),
        ]);
    }

    /**
     * Dokumen Lapor Sales menunggu validasi.
     *
     * @param  list<int>  $areaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchLapor(array $areaIds, array $filters): Collection
    {
        $query = ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)
            ->forArea($areaIds)
            ->where('status', ConsignmentStatus::MenungguValidasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->with('outlet:id,code,name', 'creator:id,name')
            ->orderBy('document_date')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->createdBy($filters['sales']);
        }

        if ($filters['dari'] !== null) {
            $query->where('document_date', '>=', $filters['dari']);
        }

        if ($filters['sampai'] !== null) {
            $query->where('document_date', '<=', $filters['sampai']);
        }

        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }

        return $query->get()->map(fn (ConsignmentDocument $d) => [
            'id' => $d->id,
            'type' => self::TYPE_LAPOR,
            'type_label' => self::TYPE_LABELS[self::TYPE_LAPOR],
            'number' => $d->number,
            'submitter' => $d->creator?->name ?? '-',
            'outlet' => $d->outlet?->name ?? '-',
            'outlet_code' => $d->outlet?->code ?? '',
            'submitted_at' => CarbonImmutable::parse($d->created_at)->setTimezone('Asia/Jakarta'),
            'value' => (int) $d->total,
            'detail_url' => route('asm.report-konsinyasi.show', $d->id),
        ]);
    }

    /**
     * Pengajuan Cuti/Sakit/Izin Sales menunggu persetujuan.
     *
     * @param  list<int>  $salesIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchSalesLeave(array $salesIds, array $filters): Collection
    {
        if ($salesIds === []) {
            return collect();
        }

        $query = LeaveRequest::query()
            ->whereIn('user_id', $salesIds)
            ->where('status', LeaveStatus::Pending)
            ->with('user:id,name,area_id', 'user.area:id,name')
            ->orderBy('created_at')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->where('user_id', $filters['sales']);
        }

        if ($filters['dari'] !== null) {
            $query->where('start_date', '>=', $filters['dari']);
        }

        if ($filters['sampai'] !== null) {
            $query->where('start_date', '<=', $filters['sampai']);
        }

        if ($filters['q'] !== '') {
            $query->where(fn ($q) => $q
                ->where('reason', 'like', '%'.$filters['q'].'%')
                ->orWhere('type', 'like', '%'.$filters['q'].'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$filters['q'].'%')));
        }

        return $query->get()->map(function (LeaveRequest $leave) {
            // Hitung jumlah hari kerja
            $period = \Carbon\CarbonPeriod::create($leave->start_date->toDateString(), $leave->end_date->toDateString());
            $workDays = 0;
            foreach ($period as $date) {
                if (\App\Services\AttendanceStatusService::isWorkDay($date->toDateString())) {
                    $workDays++;
                }
            }

            return [
                'id' => $leave->id,
                'type' => self::TYPE_SALES_LEAVE,
                'type_label' => self::TYPE_LABELS[self::TYPE_SALES_LEAVE],
                'number' => $leave->type->label().' · '.$leave->user?->name,
                'submitter' => $leave->user?->name ?? '-',
                'outlet' => $leave->user?->area?->name ?? '-',
                'outlet_code' => '',
                'submitted_at' => CarbonImmutable::parse($leave->created_at)->setTimezone('Asia/Jakarta'),
                'value' => $workDays,
                'detail_url' => route('asm.pengajuan-sales.show', ['leave' => $leave->id, 'from' => 'approval']),
            ];
        });
    }

    // -------------------------------------------------------------------------
    // HITUNGAN PRIVAT
    // -------------------------------------------------------------------------

    /** @param  list<int>  $areaIds */
    private function pendingOrderCount(array $areaIds): int
    {
        return Order::query()
            ->forArea($areaIds)
            ->where('status', OrderStatus::MenungguVerifikasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->count();
    }

    /** @param  list<int>  $areaIds */
    private function pendingLaporCount(array $areaIds): int
    {
        return ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)
            ->forArea($areaIds)
            ->where('status', ConsignmentStatus::MenungguValidasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->count();
    }

    /** @param  list<int>  $salesIds */
    private function pendingSalesLeaveCount(array $salesIds): int
    {
        if ($salesIds === []) {
            return 0;
        }

        return LeaveRequest::query()
            ->whereIn('user_id', $salesIds)
            ->where('status', LeaveStatus::Pending)
            ->count();
    }

    // -------------------------------------------------------------------------
    // HELPER
    // -------------------------------------------------------------------------

    private function validDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)?->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
