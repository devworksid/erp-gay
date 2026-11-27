<?php

namespace App\Http\Controllers\Master;

use App\Exports\ConsignmentItemsExport;
use App\Exports\OrderItemsExport;
use App\Exports\OrdersExport;
use App\Exports\ReceivableDetailSheet;
use App\Exports\ReceivablesExport;
use App\Exports\ReceivableSummarySheet;
use App\Http\Controllers\Controller;
use App\Services\ConsignmentReportService;
use App\Services\MasterDashboardService;
use App\Services\OrderReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Export Laporan (role master). Daftar laporan di config/reports.php:
 * - Lap. Order (Per order / Per item)
 * - Lap. Piutang (Ringkasan per outlet / Detail transaksi) — sumber konsinyasi, modul Kasir belum ada
 * - Lap. Konsinyasi (per item dokumen titip/lapor/retur)
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly OrderReportService $orders,
        private readonly ConsignmentReportService $consignments,
    ) {}

    public function index(Request $request): View
    {
        return view('master.reports.index', [
            'filters' => $this->orders->filters($request->query()),
            'consignmentFilters' => $this->consignments->filters($request->query()),
            'periods' => MasterDashboardService::PERIODS,
            'kinds' => OrderReportService::KINDS,
            'areas' => $this->orders->areas(),
            'creators' => $this->orders->creators(),
            'outlets' => $this->orders->outlets(),
            'consignmentOutlets' => $this->consignments->outlets(),
        ]);
    }

    /** Unduh Lap. Order (.xlsx) sesuai filter (query string). */
    public function orders(Request $request): BinaryFileResponse
    {
        $filters = $this->orders->filters($request->query());

        $export = $filters['kind'] === 'per_item'
            ? new OrderItemsExport($this->orders->items($filters))
            : new OrdersExport($this->orders->orders($filters));

        return Excel::download($export, $this->orders->filename($filters));
    }

    /** Unduh Lap. Piutang (.xlsx): sheet ringkasan/detail + sheet Info. */
    public function receivables(Request $request): BinaryFileResponse
    {
        $filters = $this->consignments->filters($request->query());

        $sheet = $filters['kind'] === 'detail'
            ? new ReceivableDetailSheet($this->consignments->receivableDetail($filters))
            : new ReceivableSummarySheet($this->consignments->receivableSummary($filters));

        return Excel::download(
            new ReceivablesExport($sheet, $this->consignments->receivableInfo($filters)),
            $this->consignments->receivableFilename($filters),
        );
    }

    /** Unduh Lap. Konsinyasi (.xlsx) sesuai filter. */
    public function consignments(Request $request): BinaryFileResponse
    {
        $filters = $this->consignments->filters($request->query());

        return Excel::download(
            new ConsignmentItemsExport($this->consignments->consignmentItems($filters)),
            $this->consignments->consignmentFilename($filters),
        );
    }
}
