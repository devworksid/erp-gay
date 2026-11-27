<?php

namespace App\Enums;

/**
 * Satuan jual produk.
 */
enum ProductUnit: string
{
    case Pcs = 'pcs';
    case Pak = 'pak';
    case Dus = 'dus';
    case Botol = 'botol';
    case Renteng = 'renteng';
    case Karton = 'karton';

    public function label(): string
    {
        return match ($this) {
            self::Pcs => 'Pcs',
            self::Pak => 'Pak',
            self::Dus => 'Dus',
            self::Botol => 'Botol',
            self::Renteng => 'Renteng',
            self::Karton => 'Karton',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
