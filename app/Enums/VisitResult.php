<?php

namespace App\Enums;

/**
 * Hasil kunjungan (kolom visits.result), diisi saat laporan/selesai.
 */
enum VisitResult: string
{
    case AdaOrder = 'ada_order';
    case TidakOrder = 'tidak_order';
    case TokoTutup = 'toko_tutup';
    case PemilikTidakAda = 'pemilik_tidak_ada';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::AdaOrder => 'Ada order',
            self::TidakOrder => 'Tidak order',
            self::TokoTutup => 'Toko tutup',
            self::PemilikTidakAda => 'Pemilik tidak ada',
            self::Lainnya => 'Lainnya',
        };
    }

    /** Keterangan singkat di kartu pilihan form laporan. */
    public function description(): string
    {
        return match ($this) {
            self::AdaOrder => 'Outlet memesan barang',
            self::TidakOrder => 'Dikunjungi, tidak memesan',
            self::TokoTutup => 'Toko tidak buka',
            self::PemilikTidakAda => 'Tidak bisa bertemu pemilik',
            self::Lainnya => 'Tulis di catatan',
        };
    }

    /** Warna teks (tanpa badge). */
    public function textClass(): string
    {
        return match ($this) {
            self::AdaOrder => 'text-emerald-700 dark:text-emerald-400',
            self::TidakOrder => 'text-slate-600 dark:text-slate-300',
            self::TokoTutup, self::PemilikTidakAda => 'text-amber-700 dark:text-amber-400',
            self::Lainnya => 'text-slate-600 dark:text-slate-300',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
