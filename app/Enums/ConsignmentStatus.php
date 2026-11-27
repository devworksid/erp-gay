<?php

namespace App\Enums;

/**
 * Status dokumen/pembayaran konsinyasi. Efek stok hanya terjadi saat tervalidasi.
 */
enum ConsignmentStatus: string
{
    case MenungguValidasi = 'menunggu_validasi';
    case Tervalidasi = 'tervalidasi';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MenungguValidasi => 'Menunggu validasi',
            self::Tervalidasi => 'Tervalidasi',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::MenungguValidasi => 'text-amber-700 dark:text-amber-400',
            self::Tervalidasi => 'text-emerald-700 dark:text-emerald-400',
            self::Ditolak => 'text-red-700 dark:text-red-400',
            self::Dibatalkan => 'text-slate-500 dark:text-slate-400',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
