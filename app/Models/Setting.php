<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan aplikasi (key-value). Baca/tulis lewat App\Services\SettingService
 * atau helper setting(), jangan langsung, supaya cache tetap sinkron.
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];
}
