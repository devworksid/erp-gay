<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kolom tanggal (tanpa jam) yang selalu disimpan sebagai "Y-m-d" dan dibaca sebagai Carbon.
 *
 * Cast 'date' bawaan menyimpan "Y-m-d H:i:s" di SQLite, sehingga query harus memakai
 * whereDate() — yang di MySQL menjadi DATE(kolom) = ? dan tidak bisa memakai index.
 * Dengan cast ini query cukup where('kolom', 'Y-m-d') di kedua database.
 */
class DateOnly implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->toDateString();
    }
}
