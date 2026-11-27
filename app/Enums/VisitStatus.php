<?php

namespace App\Enums;

/**
 * Status kunjungan outlet (kolom visits.status).
 */
enum VisitStatus: string
{
    case Berjalan = 'berjalan';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Berjalan => 'Berjalan',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /** Warna teks (tanpa badge). */
    public function textClass(): string
    {
        return match ($this) {
            self::Berjalan => 'text-blue-700 dark:text-blue-400',
            self::Selesai => 'text-emerald-700 dark:text-emerald-400',
            self::Dibatalkan => 'text-slate-400 dark:text-slate-500',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
