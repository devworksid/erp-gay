<?php

namespace App\Enums;

/**
 * Jenis dokumen konsinyasi: titip barang, lapor terjual, retur.
 */
enum ConsignmentDocumentType: string
{
    case Titip = 'titip';
    case Lapor = 'lapor';
    case Retur = 'retur';

    public function label(): string
    {
        return match ($this) {
            self::Titip => 'Titip',
            self::Lapor => 'Lapor terjual',
            self::Retur => 'Retur',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Titip => 'text-blue-700 dark:text-blue-400',
            self::Lapor => 'text-violet-700 dark:text-violet-400',
            self::Retur => 'text-rose-700 dark:text-rose-400',
        };
    }

    public function prefix(): string
    {
        return match ($this) {
            self::Titip => 'KSG',
            self::Lapor => 'KSL',
            self::Retur => 'KSR',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
