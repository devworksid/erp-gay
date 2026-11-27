<?php

namespace App\Enums;

/**
 * Status approval SKU: diajukan Logistik (pending), diputuskan Master (approved/rejected).
 * Hanya produk approved + aktif yang nanti boleh dipakai di order.
 */
enum ProductApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Pending => 'text-amber-700 dark:text-amber-400',
            self::Approved => 'text-emerald-700 dark:text-emerald-400',
            self::Rejected => 'text-red-700 dark:text-red-400',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
