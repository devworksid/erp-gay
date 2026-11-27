<?php

namespace App\Enums;

/** Kondisi barang yang diretur (hanya dipakai dokumen retur). */
enum ConsignmentCondition: string
{
    case Baik = 'baik';
    case Rusak = 'rusak';

    public function label(): string
    {
        return match ($this) {
            self::Baik => 'Baik',
            self::Rusak => 'Rusak',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Baik => 'text-emerald-700 dark:text-emerald-400',
            self::Rusak => 'text-red-700 dark:text-red-400',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
