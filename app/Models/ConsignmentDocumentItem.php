<?php

namespace App\Models;

use App\Enums\ConsignmentCondition;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item dokumen konsinyasi: produk, jumlah, harga titip snapshot, total baris,
 * dan kondisi (baik/rusak) hanya untuk retur.
 */
class ConsignmentDocumentItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'document_id',
        'product_id',
        'quantity',
        'unit_price',
        'line_total',
        'condition',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'line_total' => 'integer',
            'condition' => ConsignmentCondition::class,
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ConsignmentDocument::class, 'document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
