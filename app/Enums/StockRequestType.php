<?php

namespace App\Enums;

/**
 * Jenis pengajuan stok dari Logistik.
 * - input: menambah stok (quantity = jumlah tambahan, > 0)
 * - edit : mengoreksi stok ke angka baru (quantity = stok baru, >= 0)
 */
enum StockRequestType: string
{
    case Input = 'input';
    case Edit = 'edit';

    public function label(): string
    {
        return match ($this) {
            self::Input => 'Input stok',
            self::Edit => 'Edit stok',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Input => 'text-emerald-700 dark:text-emerald-400',
            self::Edit => 'text-amber-700 dark:text-amber-400',
        };
    }

    /** Key handler approval (config/approvals.php). */
    public function approvalKey(): string
    {
        return match ($this) {
            self::Input => 'stock_input',
            self::Edit => 'stock_edit',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
