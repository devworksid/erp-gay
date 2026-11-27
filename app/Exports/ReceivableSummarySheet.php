<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Lap. Piutang "Ringkasan per outlet". Baris dari ConsignmentReportService::receivableSummary(). */
class ReceivableSummarySheet implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function title(): string
    {
        return 'Ringkasan per outlet';
    }

    public function headings(): array
    {
        return ['Area', 'Kode outlet', 'Nama outlet', 'Total tagihan', 'Sudah dibayar', 'Sisa piutang', 'Pembayaran terakhir', 'Umur piutang (hari)'];
    }

    /** @param  object  $row */
    public function map($row): array
    {
        return [
            $row->area,
            $row->code,
            $row->name,
            $row->billed,
            $row->paid,
            $row->receivable,
            $row->last_paid_at ? Date::dateTimeToExcel(CarbonImmutable::parse($row->last_paid_at)) : null,
            $row->age_days,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'D' => RupiahFormat::FORMAT,
            'E' => RupiahFormat::FORMAT,
            'F' => RupiahFormat::FORMAT,
            'G' => 'dd/mm/yyyy',
            'H' => '#,##0',
        ];
    }
}
