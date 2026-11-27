<?php

namespace App\Enums;

/**
 * Status order outlet (definisi dari klien):
 * - Belum order : outlet terdaftar tapi belum pernah membeli.
 * - NOO (New Outlet Order)    : sudah melakukan pembelian PERTAMA.
 * - ROO (Repeat Outlet Order) : sudah membeli KEDUA kalinya atau lebih.
 *
 * EC (Effective Call) = NOO + ROO. EC bukan status tersimpan, selalu dihitung
 * (lihat isEffectiveCall() dan Outlet::scopeEffectiveCall()).
 */
enum OutletOrderStatus: string
{
    case BelumOrder = 'belum_order';
    case Noo = 'noo';
    case Roo = 'roo';

    /**
     * Satu-satunya aturan penentuan status dari jumlah order:
     * 0 -> belum order, 1 -> NOO, >= 2 -> ROO.
     */
    public static function fromOrderCount(int $count): self
    {
        return match (true) {
            $count >= 2 => self::Roo,
            $count === 1 => self::Noo,
            default => self::BelumOrder,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::BelumOrder => 'Belum order',
            self::Noo => 'NOO',
            self::Roo => 'ROO',
        };
    }

    /**
     * Keterangan singkat (dipakai di form).
     */
    public function description(): string
    {
        return match ($this) {
            self::BelumOrder => 'Belum pernah membeli',
            self::Noo => 'Sudah pembelian pertama',
            self::Roo => 'Sudah membeli 2 kali atau lebih',
        };
    }

    /**
     * Warna teks (tanpa latar/badge).
     */
    public function textClass(): string
    {
        return match ($this) {
            self::BelumOrder => 'text-slate-500 dark:text-slate-400',
            self::Noo => 'text-amber-700 dark:text-amber-400',
            self::Roo => 'text-emerald-700 dark:text-emerald-400',
        };
    }

    /**
     * EC (Effective Call): outlet yang sudah bertransaksi (NOO atau ROO).
     */
    public function isEffectiveCall(): bool
    {
        return $this !== self::BelumOrder;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Status yang dihitung sebagai EC.
     *
     * @return list<string>
     */
    public static function effectiveCallValues(): array
    {
        return [self::Noo->value, self::Roo->value];
    }
}
