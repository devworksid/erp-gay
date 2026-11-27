<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Mutasi ditolak karena saldo stok akan menjadi negatif.
 */
class InsufficientStockException extends RuntimeException
{
    public function __construct(
        public readonly int $productId,
        public readonly int $areaId,
        public readonly int $available,
        public readonly int $requested,
    ) {
        parent::__construct("Stok tidak cukup: tersedia {$available}, diminta keluar ".abs($requested).'.');
    }
}
