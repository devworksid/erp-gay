<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Lap. Piutang: sheet data ("Ringkasan per outlet" atau "Detail transaksi") + sheet "Info"
 * (sumber konsinyasi; modul Kasir belum ada). Data dari ConsignmentReportService.
 */
class ReceivablesExport implements WithMultipleSheets
{
    /** @param  list<array{0: string, 1: string}>  $info */
    public function __construct(
        private ReceivableSummarySheet|ReceivableDetailSheet $data,
        private array $info,
    ) {}

    public function sheets(): array
    {
        return [$this->data, new InfoSheet($this->info)];
    }
}
