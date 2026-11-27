<?php

namespace App\Enums;

/**
 * Status stok per produk per area: Habis (0), Menipis (<= stok minimum), Aman.
 * Satu-satunya aturan ada di for(); scope Product::stockStatus() memakai batas yang sama.
 */
enum StockStatus: string
{
    case Aman = 'aman';
    case Menipis = 'menipis';
    case Habis = 'habis';

    public static function for(int $quantity, int $minStock): self
    {
        return match (true) {
            $quantity <= 0 => self::Habis,
            $quantity <= $minStock => self::Menipis,
            default => self::Aman,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Aman => 'Aman',
            self::Menipis => 'Menipis',
            self::Habis => 'Habis',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Aman => 'text-emerald-700 dark:text-emerald-400',
            self::Menipis => 'text-amber-700 dark:text-amber-400',
            self::Habis => 'text-red-700 dark:text-red-400',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
