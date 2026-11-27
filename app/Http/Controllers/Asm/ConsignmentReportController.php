<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Asm\Concerns\ConsignmentContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\StoreConsignmentReportRequest;
use App\Models\ConsignmentDocument;
use App\Models\Outlet;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use App\Support\AsmScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lapor terjual konsinyasi (ASM): pilih outlet yang punya stok konsinyasi, isi jumlah
 * terjual per produk (maks sisa tersedia), simpan. Buatan ASM langsung tervalidasi:
 * stok konsinyasi outlet berkurang & total menjadi tagihan outlet.
 */
class ConsignmentReportController extends Controller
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
            'title' => 'Lapor Terjual',
            'subtitle' => 'Pilih outlet yang melaporkan barang titipan terjual.',
            'empty' => 'Belum ada outlet dengan stok konsinyasi di area Anda.',
            'outlets' => $this->stockOutletRows($user, fn (Outlet $o) => route('asm.consignments.report.create.form', ['outlet' => $o->id, 'visit' => $visit])),
        ]);
    }

    /** Form lapor terjual satu outlet. ?visit={id} = dari kunjungan berjalan. */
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
            'mode' => 'lapor',
            'outlet' => $outlet,
            'visit' => $visit,
            'products' => $this->service->outletStockLines($outlet),
            'summary' => $this->service->outletSummary($outlet),
        ]);
    }

    public function store(StoreConsignmentReportRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $document = $this->service->createLapor(
            $user,
            $outlet,
            $request->validated('items'),
            $this->storeVisit($request, $user, $outlet),
            $request->validated('notes'),
            (int) $request->validated('payment_amount'),
            $request->validated('paid_at'),
            $request->hasPayment() ? $request->file('payment_proof') : null,
            $request->validated('payment_notes'),
        );

        $paid = (int) $document->payment_amount;
        $message = ConsignmentController::createdMessage($document)
            .' Tagihan outlet bertambah '.ConsignmentDocument::rupiah($document->total).'.'
            .($paid > 0
                ? ' Dibayar '.ConsignmentDocument::rupiah($paid).', sisa '.ConsignmentDocument::rupiah($document->total - $paid).' menjadi piutang.'
                : ' Belum ada pembayaran; seluruh nilai menjadi piutang dan dilunasi lewat Kasir.');

        return redirect()->route('asm.consignments.documents.show', $document)->with('success', $message);
    }
}
