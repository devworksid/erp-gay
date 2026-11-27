<?php

namespace App\Models;

use App\Enums\StockStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo stok satu produk di satu area.
 * JANGAN ubah quantity langsung: selalu lewat App\Services\StockService (dengan mutasi).
 */
class ProductStock extends Model
{
    use HasFactory;

    protected $fillable = ['product_id', 'area_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** Habis / Menipis / Aman, dibanding stok minimum produk. */
    protected function status(): Attribute
    {
        return Attribute::get(fn () => StockStatus::for((int) $this->quantity, (int) ($this->product?->min_stock ?? 0)));
    }
}
