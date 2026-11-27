<?php

namespace App\Enums;

/**
 * Sumber order:
 * - Kunjungan: Take Order saat kunjungan
 * - Manual: Order tanpa kunjungan
 */
enum OrderSource: string
{
    case Kunjungan = 'kunjungan';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Kunjungan => 'Kunjungan',
            self::Manual => 'Manual',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
