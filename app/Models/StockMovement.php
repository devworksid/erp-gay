<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Catatan mutasi stok (append-only, hanya created_at). Dibuat oleh App\Services\StockService.
 * quantity bertanda (+ masuk, - keluar); balance_after = saldo area setelah mutasi.
 */
class StockMovement extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'area_id',
        'type',
        'quantity',
        'balance_after',
        'reference_type',
        'reference_id',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Dokumen asal mutasi (order, dokumen konsinyasi titip/retur). */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /** Order sumber mutasi (tipe order), atau null. Muat relasi reference lebih dulu. */
    public function orderReference(): ?Order
    {
        return $this->reference instanceof Order ? $this->reference : null;
    }

    /** Dokumen konsinyasi sumber mutasi (konsinyasi_titip / konsinyasi_kembali), atau null. */
    public function consignmentReference(): ?ConsignmentDocument
    {
        return $this->reference instanceof ConsignmentDocument ? $this->reference : null;
    }
}
