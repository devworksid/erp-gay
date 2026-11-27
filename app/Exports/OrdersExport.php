<?php

namespace App\Exports;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Lap. Order "Per order": satu baris per order. Query dari OrderReportService::orders(). */
class OrdersExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Per order';
    }

    public function headings(): array
    {
        return [
            'Tanggal', 'Nomor', 'Area', 'Kode outlet', 'Nama outlet', 'Status outlet', 'Dibuat oleh', 'Role',
            'Sumber', 'Jumlah item', 'Total (Rp)', 'Status', 'Diverifikasi oleh', 'Waktu verifikasi', 'Status pembayaran',
        ];
    }

    /** @param  Order  $order */
    public function map($order): array
    {
        return [
            Date::dateTimeToExcel($order->order_date),
            $order->number,
            $order->area?->name,
            $order->outlet?->code,
            $order->outlet?->name,
            $order->outlet?->order_status_label,
            $order->creator?->name,
            $order->creator?->roleLabel(),
            $order->source_label,
            (int) $order->items_count,
            (int) $order->total,
            $order->status_label,
            $order->verifier?->name,
            $order->verified_at ? Date::dateTimeToExcel($order->verified_at->copy()->setTimezone(Order::TIMEZONE)->toDateTime()) : null,
            $order->payment_status_label,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'J' => '#,##0',
            'K' => RupiahFormat::FORMAT,
            'N' => 'dd/mm/yyyy hh:mm',
        ];
    }
}
