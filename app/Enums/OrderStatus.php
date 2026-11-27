<?php

namespace App\Enums;

/**
 * Status order outlet:
 * - Menunggu verifikasi: Order baru dibuat (sales) atau langsung terverifikasi (ASM)
 * - Terverifikasi: Order disetujui, stok sudah dikurangi
 * - Ditolak: Order ditolak oleh verifikator
 * - Dibatalkan: Order dibatalkan oleh pembuat sebelum verifikasi
 */
enum OrderStatus: string
{
    case MenungguVerifikasi = 'menunggu_verifikasi';
    case Terverifikasi = 'terverifikasi';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MenungguVerifikasi => 'Menunggu verifikasi',
            self::Terverifikasi => 'Terverifikasi',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /**
     * Warna teks untuk status.
     */
    public function textClass(): string
    {
        return match ($this) {
            self::MenungguVerifikasi => 'text-amber-700 dark:text-amber-400',
            self::Terverifikasi => 'text-emerald-700 dark:text-emerald-400',
            self::Ditolak => 'text-red-700 dark:text-red-400',
            self::Dibatalkan => 'text-slate-500 dark:text-slate-400',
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
