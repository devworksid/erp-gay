<?php

namespace App\Enums;

/**
 * Kategori percakapan Message Box.
 */
enum MessageCategory: string
{
    case PerubahanData = 'perubahan_data';
    case ApprovalTertahan = 'approval_tertahan';
    case RevisiLaporan = 'revisi_laporan';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::PerubahanData => 'Perubahan data',
            self::ApprovalTertahan => 'Approval tertahan',
            self::RevisiLaporan => 'Revisi laporan',
            self::Lainnya => 'Lainnya',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
