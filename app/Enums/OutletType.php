<?php

namespace App\Enums;

/**
 * Tipe outlet (toko pelanggan).
 */
enum OutletType: string
{
    case Toko = 'toko';
    case Warung = 'warung';
    case Minimarket = 'minimarket';
    case Agen = 'agen';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Toko => 'Toko',
            self::Warung => 'Warung',
            self::Minimarket => 'Minimarket',
            self::Agen => 'Agen',
            self::Lainnya => 'Lainnya',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, string> value => label
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
