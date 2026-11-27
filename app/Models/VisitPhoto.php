<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto tambahan kunjungan (diunggah saat laporan). Disk privat; tampil lewat route terproteksi.
 */
class VisitPhoto extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['visit_id', 'path', 'type'];

    protected $attributes = ['type' => 'tambahan'];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn () => $this->exists ? route('visits.photos.show', $this) : null);
    }
}
