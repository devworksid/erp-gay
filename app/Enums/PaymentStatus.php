<?php

namespace App\Enums;

/**
 * Status pembayaran order (untuk modul Kasir nanti):
 * - Belum bayar: Belum ada pembayaran
 * - Sebagian: Sudah bayar sebagian
 * - Lunas: Sudah bayar penuh
 */
enum PaymentStatus: string
{
    case BelumBayar = 'belum_bayar';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';

    public function label(): string
    {
        return match ($this) {
            self::BelumBayar => 'Belum bayar',
            self::Sebagian => 'Sebagian',
            self::Lunas => 'Lunas',
        };
    }

    /**
     * Warna teks untuk status.
     */
    public function textClass(): string
    {
        return match ($this) {
            self::BelumBayar => 'text-red-700 dark:text-red-400',
            self::Sebagian => 'text-amber-700 dark:text-amber-400',
            self::Lunas => 'text-emerald-700 dark:text-emerald-400',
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
