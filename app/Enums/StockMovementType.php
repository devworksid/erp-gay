<?php

namespace App\Enums;

/**
 * Jenis mutasi stok. quantity bertanda: + masuk, - keluar.
 */
enum StockMovementType: string
{
    case StokMasuk = 'stok_masuk';
    case Penyesuaian = 'penyesuaian';
    case Order = 'order';
    case Retur = 'retur';
    case KonsinyasiTitip = 'konsinyasi_titip';
    case KonsinyasiKembali = 'konsinyasi_kembali';

    public function label(): string
    {
        return match ($this) {
            self::StokMasuk => 'Stok masuk',
            self::Penyesuaian => 'Penyesuaian',
            self::Order => 'Order',
            self::Retur => 'Retur',
            self::KonsinyasiTitip => 'Konsinyasi titip',
            self::KonsinyasiKembali => 'Konsinyasi kembali',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
