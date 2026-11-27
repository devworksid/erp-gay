<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Sheet "Info": keterangan laporan (sumber data, filter, catatan) sebagai pasangan label–isi. */
class InfoSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /** @param  list<array{0: string, 1: string}>  $rows */
    public function __construct(private array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['Keterangan', 'Isi'];
    }

    public function title(): string
    {
        return 'Info';
    }
}
