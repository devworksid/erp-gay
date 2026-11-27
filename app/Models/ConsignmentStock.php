<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sisa barang titipan di satu outlet untuk satu produk.
 * Hanya diubah saat dokumen tervalidasi (titip bertambah, lapor/retur berkurang).
 */
class ConsignmentStock extends Model
{
    use HasFactory;

    protected $fillable = [
        'outlet_id',
        'product_id',
        'quantity',
        'unit_price',
        'last_titip_at',
    ];

    protected $attributes = [
        'quantity' => 0,
        'unit_price' => 0,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'last_titip_at' => 'datetime',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Nilai sisa titipan (sisa unit × harga titip terakhir). */
    protected function value(): Attribute
    {
        return Attribute::get(fn () => $this->quantity * $this->unit_price);
    }

    public function scopePositive(Builder $query): void
    {
        $query->where('quantity', '>', 0);
    }

    public function scopeForOutlet(Builder $query, int|string $outletId): void
    {
        $query->where('outlet_id', $outletId);
    }
}
