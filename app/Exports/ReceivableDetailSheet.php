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

/** Lap. Piutang "Detail transaksi" (lapor terjual & pembayaran). Baris dari ConsignmentReportService::receivableDetail(). */
class ReceivableDetailSheet implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function title(): string
    {
        return 'Detail transaksi';
    }

    public function headings(): array
    {
        return ['Tanggal', 'Nomor', 'Jenis', 'Area', 'Kode outlet', 'Nama outlet', 'Nilai', 'Dibuat oleh', 'Status'];
    }

    /** @param  object  $row */
    public function map($row): array
    {
        return [
            Date::dateTimeToExcel(CarbonImmutable::parse($row->date)),
            $row->number,
            $row->type,
            $row->area,
            $row->outlet_code,
            $row->outlet_name,
            $row->amount,
            $row->creator,
            $row->status,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'G' => RupiahFormat::FORMAT,
        ];
    }
}
