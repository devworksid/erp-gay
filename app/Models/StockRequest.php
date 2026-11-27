<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\StockRequestType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Pengajuan input/edit stok dari Logistik. Dibuat lewat App\Services\StockRequestService,
 * diputuskan Master di halaman Approval (StockInput/StockEditApprovalHandler).
 * Stok baru berubah saat disetujui, lewat StockService (stock_movement_id).
 */
class StockRequest extends Model
{
    public const ATTACHMENT_DIR = 'stock-requests';

    protected $fillable = [
        'type',
        'product_id',
        'area_id',
        'quantity',
        'stock_at_request',
        'reason',
        'attachment_path',
        'status',
        'submitted_by',
        'decided_by',
        'decided_at',
        'rejection_note',
        'stock_movement_id',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'type' => StockRequestType::class,
            'status' => RequestStatus::class,
            'quantity' => 'integer',
            'stock_at_request' => 'integer',
            'decided_at' => 'datetime',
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

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function scopePending(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), RequestStatus::Pending->value);
    }

    public function isPending(): bool
    {
        return $this->status === RequestStatus::Pending;
    }

    protected function attachmentUrl(): Attribute
    {
        return Attribute::get(function () {
            if (blank($this->attachment_path)) {
                return null;
            }
            $disk = Storage::disk('public');

            return $disk->exists($this->attachment_path) ? $disk->url($this->attachment_path) : null;
        });
    }

    public function typeLabel(): string
    {
        return $this->type->label();
    }

    public function typeClass(): string
    {
        return $this->type->textClass();
    }

    public function statusLabel(): string
    {
        return $this->status->label();
    }

    public function statusClass(): string
    {
        return $this->status->textClass();
    }
}
