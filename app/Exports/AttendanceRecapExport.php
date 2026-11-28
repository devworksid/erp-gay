<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class AttendanceRecapExport implements FromCollection, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private $recap,
        private array $filters
    ) {}

    public function collection()
    {
        return $this->recap;
    }

    public function headings(): array
    {
        return [
            'Nama Sales',
            'Hari Kerja',
            'Hadir',
            'Terlambat (Hari)',
            'Terlambat (Menit)',
            'Tidak Hadir',
            'Cuti',
            'Izin',
            'Sakit',
            'Tidak Absen Pulang',
            'Persentase Kehadiran',
        ];
    }

    public function map($row): array
    {
        return [
            $row['user']->name,
            $row['work_days'],
            $row['present'],
            $row['late_days'],
            $row['late_minutes'],
            $row['absent'],
            $row['cuti'],
            $row['izin'],
            $row['sakit'],
            $row['no_check_out'],
            $row['percent'] !== null ? $row['percent'].'%' : '-',
        ];
    }

    public function title(): string
    {
        return 'Rekap Absensi '.$this->filters['from'].' sd '.$this->filters['to'];
    }
}
