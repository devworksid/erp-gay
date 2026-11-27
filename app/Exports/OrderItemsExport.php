<?php

namespace App\Exports;

use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Lap. Order "Per item": satu baris per item order. Query dari OrderReportService::items(). */
class OrderItemsExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Per item';
    }

    public function headings(): array
    {
        return ['Tanggal', 'Nomor', 'Area', 'Outlet', 'SKU', 'Produk', 'Satuan', 'Jumlah', 'Harga', 'Subtotal', 'Status order', 'Dibuat oleh'];
    }

    /** @param  OrderItem  $item */
    public function map($item): array
    {
        $order = $item->order;

        return [
            Date::dateTimeToExcel($order->order_date),
            $order->number,
            $order->area?->name,
            $order->outlet?->name,
            $item->product?->sku,
            $item->product?->name,
            $item->unit,
            (int) $item->quantity,
            (int) $item->unit_price,
            (int) $item->line_total,
            $order->status_label,
            $order->creator?->name,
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
