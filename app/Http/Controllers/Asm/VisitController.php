<?php

namespace App\Http\Controllers\Asm;

use App\Enums\OutletOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Visit\CheckInVisitRequest;
use App\Http\Requests\Visit\FinishVisitRequest;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Check-In & Visit Outlet (role ASM). Logika inti di VisitService (dipakai juga oleh Sales nanti).
 *
 * - Outlet di luar area ASM / nonaktif -> 404.
 * - Laporan, selesai, batal: hanya kunjungan milik sendiri (lainnya -> 404).
 * - Detail: pemilik atau ASM atasan pemilik (VisitPolicy), lainnya -> 404.
 */
class VisitController extends Controller
{
    public const NO_AREA_MESSAGE = 'Anda belum ditugaskan ke area mana pun. Hubungi Master.';

    /** Order dari kunjungan (Take Order) untuk ringkasan "Order: SO-... · Rp..." (partial asm.visits._orders). */
    public const ORDERS_RELATION = 'orders:id,visit_id,number,total,status';

    /** Titip konsinyasi dari kunjungan (partial asm.visits._orders). */
    public const CONSIGNMENT_RELATION = 'consignmentDocuments:id,visit_id,created_by,number,type,total,status,document_date';

    /** Pembayaran konsinyasi dari kunjungan (partial asm.visits._orders). */
    public const CONSIGNMENT_PAYMENT_RELATION = 'consignmentPayments:id,visit_id,created_by,number,amount,status';

    public function __construct(
        private readonly VisitService $service,
        private readonly ConsignmentService $consignments,
    )
    {
    }

    /** Kunjungan hari ini. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $active = $this->service->activeVisitFor($user)?->load('outlet:id,code,name,address,deleted_at', 'task:id,sequence', self::ORDERS_RELATION, self::CONSIGNMENT_RELATION, self::CONSIGNMENT_PAYMENT_RELATION);

        $visits = Visit::query()
            ->where('user_id', $user->id)
            ->onDay()
            ->with('outlet:id,code,name,deleted_at')
            ->orderByDesc('check_in_at')
            ->get();

        return view('asm.visits.index', [
            'active'   => $active,
            'consignmentSummary' => $active?->outlet ? $this->consignments->outletSummary($active->outlet) : null,
            'visits'   => $visits,
            'hasAreas' => AsmScope::for($user)->hasAreas(),
            'today'    => CarbonImmutable::now(Visit::TIMEZONE)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
        ]);
    }

    /** Pilih outlet (diurutkan dari yang terdekat di browser bila lokasi diizinkan). */
    public function start(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($redirect = $this->guardStart($user)) {
            return $redirect;
        }

        $planned = DailyTask::query()->forSales($user->id)->onDate(DailyTask::today())
            ->where('status', 'dijadwalkan')->pluck('sequence', 'outlet_id');

        $outlets = $this->service->visitableOutlets($user)
            ->with('area:id,name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'latitude', 'longitude', 'order_status', 'area_id'])
            ->map(fn (Outlet $o) => [
                'id'          => $o->id,
                'code'        => $o->code,
                'name'        => $o->name,
                'address'     => Str::limit((string) $o->address, 70),
                'area'        => $o->area?->name,
                'lat'         => $o->latitude !== null ? (float) $o->latitude : null,
                'lng'         => $o->longitude !== null ? (float) $o->longitude : null,
                'statusLabel' => $o->order_status_label,
                'statusClass' => $o->order_status?->textClass() ?? OutletOrderStatus::BelumOrder->textClass(),
                'planned'     => $planned->has($o->id),
                'url'         => route('asm.visits.check-in', $o),
            ])->values();

        return view('asm.visits.start', ['outlets' => $outlets]);
    }

    /** Halaman check-in satu outlet. */
    public function checkInForm(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->service->canVisit($user, $outlet), 404);
        if ($redirect = $this->guardStart($user)) {
            return $redirect;
        }

        $outlet->loadMissing('area:id,name');

        return view('asm.visits.check-in', [
            'outlet' => $outlet,
            'task'   => $this->service->plannedTask($user, $outlet),
            'config' => [
                'outlet'      => $outlet->latitude !== null && $outlet->longitude !== null
                    ? ['lat' => (float) $outlet->latitude, 'lng' => (float) $outlet->longitude] : null,
                'maxDistance' => VisitService::maxDistance(),
                'maxAccuracy' => VisitService::maxAccuracy(),
                'allowNoLocation' => (bool) config('visits.allow_without_outlet_location', true),
                'allowOutside' => (bool) config('visits.allow_outside_radius', false),
                'photoMaxWidth' => (int) config('visits.photo_max_width', 1280),
                'photoQuality' => (float) config('visits.photo_quality', 0.8),
            ],
        ]);
    }

    public function checkIn(CheckInVisitRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->service->canVisit($user, $outlet), 404);

        $visit = $this->service->checkIn(
            $user,
            $outlet,
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude'),
            (float) $request->validated('accuracy'),
            $request->file('photo'),
        );

        return redirect()->route('asm.visits.index')
            ->with('success', "Check-in di {$outlet->name} berhasil pukul ".Visit::clock($visit->check_in_at).'.');
    }

    /** Form laporan (hanya kunjungan berjalan milik sendiri). */
    public function report(Request $request, Visit $visit): View|RedirectResponse
    {
        $this->ensureOwner($request->user(), $visit);
        if (! $visit->isRunning()) {
            return redirect()->route('asm.visits.show', $visit)->with('error', 'Kunjungan ini sudah tidak berjalan.');
        }

        $visit->load('outlet:id,code,name,address,deleted_at', self::ORDERS_RELATION, self::CONSIGNMENT_RELATION, self::CONSIGNMENT_PAYMENT_RELATION);

        return view('asm.visits.report', [
            'visit'  => $visit,
            'consignmentSummary' => $visit->outlet ? $this->consignments->outletSummary($visit->outlet) : null,
            'config' => [
                'photoMaxWidth' => (int) config('visits.photo_max_width', 1280),
                'photoQuality'  => (float) config('visits.photo_quality', 0.8),
                'maxPhotos'     => (int) config('visits.max_extra_photos', 3),
            ],
        ]);
    }

    public function finish(FinishVisitRequest $request, Visit $visit): RedirectResponse
    {
        $this->ensureOwner($request->user(), $visit);

        $lat = $request->validated('latitude');
        $lng = $request->validated('longitude');
        $visit = $this->service->finish(
            $visit,
            $request->validated('result'),
            $request->validated('notes'),
            $request->file('photos', []),
            $lat === null ? null : (float) $lat,
            $lng === null ? null : (float) $lng,
        );

        return redirect()->route('asm.visits.index')
            ->with('success', 'Kunjungan ke '.$visit->outlet?->name.' selesai ('.$visit->duration_label.').');
    }

    public function cancel(Request $request, Visit $visit): RedirectResponse
    {
        $this->ensureOwner($request->user(), $visit);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            ['reason.required' => 'Alasan pembatalan wajib diisi.', 'reason.max' => 'Alasan maksimal 255 karakter.'],
        );

        $this->service->cancel($visit, $data['reason']);

        return redirect()->route('asm.visits.index')->with('success', 'Kunjungan ke '.$visit->outlet?->name.' dibatalkan.');
    }

    public function show(Request $request, Visit $visit): View
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $visit), 404);

        $visit->load(\App\Http\Controllers\Master\VisitController::DETAIL_RELATIONS);

        return view('asm.visits.show', ['visit' => $visit]);
    }

    // ------------------------------------------------------------------

    private function guardStart(User $user): ?RedirectResponse
    {
        if (! AsmScope::for($user)->hasAreas()) {
            return redirect()->route('asm.visits.index')->with('error', self::NO_AREA_MESSAGE);
        }
        if ($this->service->activeVisitFor($user)) {
            return redirect()->route('asm.visits.index')->with('error', 'Masih ada kunjungan yang berjalan. Selesaikan atau batalkan dulu.');
        }

        return null;
    }

    private function ensureOwner(User $user, Visit $visit): void
    {
        abort_unless(Gate::forUser($user)->allows('update', $visit), 404);
    }
}
