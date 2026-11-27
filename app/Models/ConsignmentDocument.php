<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Dokumen konsinyasi: titip (KSG-), lapor terjual (KSL-), retur (KSR-).
 * Nomor berurutan per jenis per hari. Efek stok HANYA saat status tervalidasi.
 */
class ConsignmentDocument extends Model
{
    use HasFactory;

    public const TIMEZONE = 'Asia/Jakarta';

    /** Relasi untuk halaman detail dokumen. */
    public const DETAIL_RELATIONS = [
        'outlet:id,code,name,address,area_id,deleted_at',
        'area:id,name',
        'items.product:id,sku,name,deleted_at',
        'visit:id,user_id,status,check_in_at',
        'creator:id,name,role,deleted_at',
        'validator:id,name,deleted_at',
        'canceller:id,name,deleted_at',
    ];

    protected $fillable = [
        'number',
        'type',
        'outlet_id',
        'area_id',
        'visit_id',
        'created_by',
        'document_date',
        'status',
        'total',
        'loss_total',
        'notes',
        'reason',
        'payment_amount',
        'paid_at',
        'payment_proof_path',
        'payment_notes',
        'validated_by',
        'validated_at',
        'rejection_note',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $attributes = [
        'status' => 'menunggu_validasi',
        'total' => 0,
        'loss_total' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ConsignmentDocumentType::class,
            'status' => ConsignmentStatus::class,
            'document_date' => DateOnly::class,
            'paid_at' => DateOnly::class,
            'total' => 'integer',
            'loss_total' => 'integer',
            'payment_amount' => 'integer',
            'validated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by')->withTrashed();
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ConsignmentDocumentItem::class, 'document_id');
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->status?->label() ?? '-');
    }

    protected function typeLabel(): Attribute
    {
        return Attribute::get(fn () => $this->type?->label() ?? '-');
    }

    public static function rupiah(int|float|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    public static function clock(?\DateTimeInterface $at): ?string
    {
        return $at ? CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('H.i') : null;
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    public function scopeType(Builder $query, ConsignmentDocumentType|string $type): void
    {
        $query->where('type', $type instanceof ConsignmentDocumentType ? $type->value : $type);
    }

    public function scopeStatus(Builder $query, ConsignmentStatus|string $status): void
    {
        $query->where('status', $status instanceof ConsignmentStatus ? $status->value : $status);
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', ConsignmentStatus::MenungguValidasi->value);
    }

    public function scopeValidated(Builder $query): void
    {
        $query->where('status', ConsignmentStatus::Tervalidasi->value);
    }

    public function scopeInPeriod(Builder $query, ?string $start = null, ?string $end = null): void
    {
        if ($start !== null) {
            $query->where('document_date', '>=', $start);
        }
        if ($end !== null) {
            $query->where('document_date', '<=', $end);
        }
    }

    public function scopeForArea(Builder $query, int|string|array $areaId): void
    {
        if (is_array($areaId)) {
            $query->whereIn('area_id', $areaId);
        } else {
            $query->where('area_id', $areaId);
        }
    }

    public function scopeForOutlet(Builder $query, int|string $outletId): void
    {
        $query->where('outlet_id', $outletId);
    }

    public function scopeCreatedBy(Builder $query, int|string $userId): void
    {
        $query->where('created_by', $userId);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('number', 'like', $like)
                ->orWhereHas('outlet', fn (Builder $sub) => $sub
                    ->where('name', 'like', $like)->orWhere('code', 'like', $like));
        });
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /**
     * Nomor berikutnya: PREFIX-YYYYMMDD-0001, berurutan per jenis per hari.
     */
    public static function nextNumber(ConsignmentDocumentType|string $type, string $date): string
    {
        $prefix = ($type instanceof ConsignmentDocumentType ? $type : ConsignmentDocumentType::from($type))->prefix();
        $dateKey = str_replace('-', '', $date);
        $pattern = $prefix.'-'.$dateKey.'-';

        return DB::transaction(function () use ($pattern) {
            $last = static::where('number', 'like', $pattern.'%')
                ->lockForUpdate()
                ->orderByDesc('number')
                ->value('number');

            $sequence = $last ? (int) substr($last, strlen($pattern)) : 0;

            return $pattern.str_pad((string) ($sequence + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
