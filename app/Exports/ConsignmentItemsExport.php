<?php

namespace App\Exports;

use App\Models\ConsignmentDocumentItem;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Lap. Konsinyasi: satu baris per item dokumen tervalidasi. Query dari ConsignmentReportService::consignmentItems(). */
class ConsignmentItemsExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Konsinyasi';
    }

    public function headings(): array
    {
        return ['Tanggal', 'Nomor', 'Jenis', 'Area', 'Outlet', 'SKU', 'Produk', 'Jumlah', 'Harga', 'Subtotal', 'Kondisi', 'Status', 'Dibuat oleh'];
    }

    /** @param  ConsignmentDocumentItem  $item */
    public function map($item): array
    {
        $document = $item->document;

        return [
            Date::dateTimeToExcel($document->document_date),
            $document->number,
            $document->type_label,
            $document->area?->name,
            $document->outlet?->name,
            $item->product?->sku,
            $item->product?->name,
            (int) $item->quantity,
            (int) $item->unit_price,
            (int) $item->line_total,
            $item->condition?->label(),
            $document->status_label,
            $document->creator?->name,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'H' => '#,##0',
            'I' => RupiahFormat::FORMAT,
            'J' => RupiahFormat::FORMAT,
        ];
    }
}
