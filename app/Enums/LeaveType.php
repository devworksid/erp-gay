<?php

namespace App\Enums;

/**
 * Jenis pengajuan tidak masuk kerja.
 */
enum LeaveType: string
{
    case Cuti = 'cuti';
    case Sakit = 'sakit';
    case Izin = 'izin';

    public function label(): string
    {
        return match ($this) {
            self::Cuti => 'Cuti',
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
        };
    }

    public function textClass(): string
    {
        return 'text-blue-700 dark:text-blue-400';
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
