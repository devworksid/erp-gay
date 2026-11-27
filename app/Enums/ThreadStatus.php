<?php

namespace App\Enums;

/**
 * Status percakapan Message Box. Selesai = tidak bisa dibalas sampai dibuka kembali.
 */
enum ThreadStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Closed => 'Selesai',
        };
    }

    public function textClass(): string
    {
        return match ($this) {
            self::Open => 'text-blue-700 dark:text-blue-400',
            self::Closed => 'text-emerald-700 dark:text-emerald-400',
        };
    }
}
