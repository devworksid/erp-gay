<?php

namespace App\Enums;

/** Metode pembayaran tagihan konsinyasi. */
enum ConsignmentPaymentMethod: string
{
    case Tunai = 'tunai';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::Transfer => 'Transfer',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Tunai => 'text-emerald-700 dark:text-emerald-400',
            self::Transfer => 'text-blue-700 dark:text-blue-400',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
