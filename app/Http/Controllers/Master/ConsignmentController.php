<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Services\ConsignmentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Detail dokumen & pembayaran konsinyasi (role master, READ-ONLY). Tampilan bersama dengan ASM
 * (partial consignments._document-detail / _payment-detail), tanpa tombol aksi.
 * Bukti pembayaran lewat route consignments.payments.proof (master diizinkan).
 */
class ConsignmentController extends Controller
{
    public function __construct(private readonly ConsignmentService $service) {}

    public function document(Request $request, ConsignmentDocument $document): View
    {
        $document->load(ConsignmentDocument::DETAIL_RELATIONS);

        return view('master.consignments.document', [
            'document' => $document,
            'backUrl' => $this->backUrl($request, $document->outlet_id),
        ]);
    }

    public function payment(Request $request, ConsignmentPayment $payment): View
    {
        $payment->load(ConsignmentPayment::DETAIL_RELATIONS);

        return view('master.consignments.payment', [
            'payment' => $payment,
            'summary' => $payment->outlet ? $this->service->outletSummary($payment->outlet) : null,
            'backUrl' => $this->backUrl($request, $payment->outlet_id),
        ]);
    }

    /** Kembali ke halaman asal (mis. detail outlet / laporan logistik) bila dari panel master. */
    private function backUrl(Request $request, int $outletId): string
    {
        $previous = url()->previous();

        return $previous !== $request->fullUrl() && str_starts_with($previous, url('/master'))
            ? $previous
            : route('master.outlets.show', $outletId);
    }
}
