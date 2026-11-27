<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Asm\Concerns\ConsignmentContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\StoreConsignmentReturnRequest;
use App\Models\Outlet;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use App\Support\AsmScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Retur konsinyasi (ASM): pilih outlet yang punya stok konsinyasi, isi jumlah & kondisi
 * (baik/rusak) per produk dan alasan retur. Buatan ASM langsung tervalidasi: stok konsinyasi
 * berkurang, item baik kembali ke stok area, item rusak dicatat sebagai nilai kerugian.
 */
class ConsignmentReturnController extends Controller
{
    use ConsignmentContext;

    public function __construct(
        private readonly ConsignmentService $service,
        private readonly VisitService $visits,
    ) {}

    /** Pilih outlet (hanya outlet dengan stok konsinyasi > 0). */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! AsmScope::for($user)->hasAreas()) {
            return redirect()->route('asm.consignments.index')->with('error', VisitController::NO_AREA_MESSAGE);
        }

        $visit = $this->visitParam($request);

        return view('asm.consignments.create', [
            'title' => 'Retur Konsinyasi',
            'subtitle' => 'Pilih outlet yang mengembalikan barang titipan.',
            'empty' => 'Belum ada outlet dengan stok konsinyasi di area Anda.',
            'outlets' => $this->stockOutletRows($user, fn (Outlet $o) => route('asm.consignments.return.create.form', ['outlet' => $o->id, 'visit' => $visit])),
        ]);
    }

    /** Form retur satu outlet. ?visit={id} = dari kunjungan berjalan. */
    public function form(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $visit = $this->formVisit($request, $user, $outlet);
        if ($visit instanceof RedirectResponse) {
            return $visit;
        }

        $outlet->loadMissing('area:id,name');

        return view('asm.consignments.items-form', [
            'mode' => 'retur',
            'outlet' => $outlet,
            'visit' => $visit,
            'products' => $this->service->outletStockLines($outlet),
            'summary' => $this->service->outletSummary($outlet),
        ]);
    }

    public function store(StoreConsignmentReturnRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $document = $this->service->createRetur(
            $user,
            $outlet,
            $request->validated('items'),
            $request->validated('reason'),
            $this->storeVisit($request, $user, $outlet),
        );

        return redirect()->route('asm.consignments.documents.show', $document)
            ->with('success', ConsignmentController::createdMessage($document));
    }
}
