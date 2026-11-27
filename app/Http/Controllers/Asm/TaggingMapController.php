<?php

namespace App\Http\Controllers\Asm;

use App\Enums\OutletOrderStatus;
use App\Enums\RequestStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\OutletLocationRequestRequest;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\Visit;
use App\Services\OutletChangeRequestService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Tagging Map (role ASM): peta outlet AKTIF di area ASM (AsmScope). ASM tidak mengubah lokasi
 * langsung: titik baru diajukan lewat OutletChangeRequestService::submit() (latitude & longitude
 * saja) dan diterapkan setelah disetujui Master (Approval "Perubahan data outlet").
 *
 * Memakai komponen peta master (resources/js/maps/outlet-map.js) dalam mode pengajuan
 * (config.requestUrl). Outlet di luar area ASM -> 404.
 */
class TaggingMapController extends Controller
{
    public const FILTER_EC = 'ec';

    /** Lama catatan penolakan pengajuan lokasi ditampilkan di popup (hari). */
    public const REJECTED_NOTE_DAYS = 7;

    public function __construct(private readonly OutletChangeRequestService $changes)
    {
    }

    public function index(Request $request): View
    {
        $scope = AsmScope::for($request->user());

        return view('asm.tagging-map.index', [
            'filters'     => $this->filters($request, $scope),
            'areaOptions' => $scope->areas(),
            'hasAreas'    => $scope->hasAreas(),
        ]);
    }

    /** Outlet aktif di area ASM untuk peta (sudah & belum punya titik). Cari teks di browser. */
    public function outlets(Request $request): JsonResponse
    {
        $scope = AsmScope::for($request->user());
        $filters = $this->filters($request, $scope);

        $outlets = $this->scoped($scope)
            ->select(['id', 'code', 'name', 'area_id', 'order_status', 'owner_name', 'phone', 'address', 'latitude', 'longitude', 'is_active'])
            ->with('area:id,name')
            ->when($filters['area'] !== '', fn (Builder $q) => $q->inArea($filters['area']))
            ->when($filters['status'] === self::FILTER_EC, fn (Builder $q) => $q->effectiveCall())
            ->when(in_array($filters['status'], OutletOrderStatus::values(), true),
                fn (Builder $q) => $q->where('order_status', $filters['status']))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $extra = $this->extras($outlets->pluck('id')->all());

        return response()->json([
            'data' => $outlets->map(fn (Outlet $o) => $this->present($o, $extra))->values(),
        ]);
    }

    /** Ajukan titik lokasi (JSON). Pending lain / titik sama -> 422 (ValidationException). */
    public function requestLocation(OutletLocationRequestRequest $request, Outlet $outlet): JsonResponse
    {
        $scope = AsmScope::for($request->user());
        abort_unless($this->scoped($scope)->whereKey($outlet->id)->exists(), 404);

        $this->changes->submit($outlet, [
            'latitude'  => $request->validated('latitude'),
            'longitude' => $request->validated('longitude'),
        ], $request->validated('reason'), $request->user());

        $outlet->loadMissing('area:id,name');

        return response()->json([
            'message' => "Lokasi {$outlet->name} diajukan. Menunggu persetujuan Master.",
            'data'    => $this->present($outlet, $this->extras([$outlet->id])),
        ]);
    }

    // ------------------------------------------------------------------

    private function scoped(AsmScope $scope): Builder
    {
        return $scope->applyAreaScope(Outlet::query()->active());
    }

    /**
     * Data tambahan per outlet, masing-masing satu query (tanpa N+1):
     * pengajuan pending, penolakan lokasi terbaru (<= 7 hari), titik kunjungan selesai terakhir.
     *
     * @param  list<int>  $ids
     * @return array{pending: Collection, rejected: Collection, visits: Collection}
     */
    private function extras(array $ids): array
    {
        if ($ids === []) {
            return ['pending' => collect(), 'rejected' => collect(), 'visits' => collect()];
        }

        $pending = OutletChangeRequest::query()->pending()
            ->whereIn('outlet_id', $ids)
            ->orderByDesc('id')
            ->get(['id', 'outlet_id', 'changes', 'created_at'])
            ->unique('outlet_id')
            ->keyBy('outlet_id');

        $rejected = OutletChangeRequest::query()
            ->where('status', RequestStatus::Rejected->value)
            ->whereIn('outlet_id', $ids)
            ->where('decided_at', '>=', now()->subDays(self::REJECTED_NOTE_DAYS))
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->get(['id', 'outlet_id', 'changes', 'rejection_note', 'decided_at'])
            ->filter(fn (OutletChangeRequest $r) => $r->changesLocation())
            ->unique('outlet_id')
            ->keyBy('outlet_id');

        $visits = Visit::query()
            ->whereIn('id', Visit::query()
                ->selectRaw('MAX(id)')
                ->whereIn('outlet_id', $ids)
                ->where('status', VisitStatus::Selesai->value)
                ->groupBy('outlet_id'))
            ->get(['id', 'outlet_id', 'check_in_latitude', 'check_in_longitude', 'check_in_accuracy', 'check_in_at'])
            ->keyBy('outlet_id');

        return ['pending' => $pending, 'rejected' => $rejected, 'visits' => $visits];
    }

    /**
     * Field ringan sama dengan Tagging Map master, ditambah status pengajuan & titik kunjungan.
     *
     * @return array<string, mixed>
     */
    private function present(Outlet $o, array $extra): array
    {
        $date = fn ($at) => $at ? CarbonImmutable::instance($at)->setTimezone(Visit::TIMEZONE)->locale('id')->isoFormat('D MMM YYYY') : null;

        /** @var OutletChangeRequest|null $pending */
        $pending = $extra['pending']->get($o->id);
        $pendingLocation = null;
        if ($pending && $pending->changesLocation()) {
            $set = $pending->changeSet();
            $lat = $set['latitude']['new'] ?? $o->latitude;
            $lng = $set['longitude']['new'] ?? $o->longitude;
            $pendingLocation = $lat !== null && $lng !== null
                ? ['lat' => (float) $lat, 'lng' => (float) $lng, 'submitted_at' => $date($pending->created_at)]
                : null;
        }

        /** @var OutletChangeRequest|null $rejected */
        $rejected = $pending ? null : $extra['rejected']->get($o->id);
        /** @var Visit|null $visit */
        $visit = $extra['visits']->get($o->id);

        return [
            'id'           => $o->id,
            'code'         => $o->code,
            'name'         => $o->name,
            'area'         => $o->area?->name,
            'order_status' => $o->order_status?->value,
            'owner_name'   => $o->owner_name,
            'phone'        => $o->phone,
            'address'      => $o->address,
            'latitude'     => $o->latitude === null ? null : (float) $o->latitude,
            'longitude'    => $o->longitude === null ? null : (float) $o->longitude,
            'is_active'    => (bool) $o->is_active,
            'url'          => null, // ASM belum punya halaman detail outlet
            // Ada pengajuan perubahan apa pun yang pending -> tidak bisa mengajukan lagi.
            'pending'          => $pending !== null,
            'pending_location' => $pendingLocation,
            'rejected_note'    => $rejected ? ($rejected->rejection_note ?: 'Tanpa catatan.') : null,
            'last_visit_location' => $visit ? [
                'lat'      => (float) $visit->check_in_latitude,
                'lng'      => (float) $visit->check_in_longitude,
                'accuracy' => (int) round((float) $visit->check_in_accuracy),
                'date'     => $date($visit->check_in_at),
            ] : null,
        ];
    }

    /** @return array{area: string, status: string} */
    private function filters(Request $request, AsmScope $scope): array
    {
        $area = (string) $request->query('area', '');
        $status = (string) $request->query('status', '');

        return [
            'area'   => $scope->owns($area) ? $area : '',
            'status' => in_array($status, [...OutletOrderStatus::values(), self::FILTER_EC], true) ? $status : '',
        ];
    }
}
