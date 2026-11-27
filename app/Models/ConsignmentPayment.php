<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ConsignmentPaymentMethod;
use App\Enums\ConsignmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Pembayaran tagihan konsinyasi dari outlet (KSP-YYYYMMDD-0001).
 * Jumlah yang dibayar mengurangi piutang hanya saat status tervalidasi.
 * Bukti (foto nota) di disk privat, ditampilkan lewat route consignments.payments.proof.
 */
class ConsignmentPayment extends Model
{
    use HasFactory;

    public const NUMBER_PREFIX = 'KSP';

    /** Relasi untuk halaman detail pembayaran. */
    public const DETAIL_RELATIONS = [
        'outlet:id,code,name,address,area_id,deleted_at',
        'area:id,name',
        'visit:id,user_id,status,check_in_at',
        'creator:id,name,role,deleted_at',
        'validator:id,name,deleted_at',
        'canceller:id,name,deleted_at',
    ];

    protected $fillable = [
        'number',
        'outlet_id',
        'area_id',
        'visit_id',
        'created_by',
        'amount',
        'paid_at',
        'method',
        'proof_path',
        'notes',
        'status',
        'validated_by',
        'validated_at',
        'rejection_note',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $attributes = [
        'status' => 'menunggu_validasi',
        'amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => DateOnly::class,
            'method' => ConsignmentPaymentMethod::class,
            'status' => ConsignmentStatus::class,
            'validated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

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

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->status?->label() ?? '-');
    }

    protected function methodLabel(): Attribute
    {
        return Attribute::get(fn () => $this->method?->label() ?? '-');
    }

    /** URL bukti pembayaran (route terproteksi), null bila tidak ada. */
    protected function proofUrl(): Attribute
    {
        return Attribute::get(fn () => $this->proof_path ? route('consignments.payments.proof', $this->id) : null);
    }

    public function scopeValidated(Builder $query): void
    {
        $query->where('status', ConsignmentStatus::Tervalidasi->value);
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', ConsignmentStatus::MenungguValidasi->value);
    }

    public function scopeForOutlet(Builder $query, int|string $outletId): void
    {
        $query->where('outlet_id', $outletId);
    }

    public function scopeCreatedBy(Builder $query, int|string $userId): void
    {
        $query->where('created_by', $userId);
    }

    public function scopeInPeriod(Builder $query, ?string $start = null, ?string $end = null): void
    {
        if ($start !== null) {
            $query->where('paid_at', '>=', $start);
        }
        if ($end !== null) {
            $query->where('paid_at', '<=', $end);
        }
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

    public static function nextNumber(string $date): string
    {
        $pattern = self::NUMBER_PREFIX.'-'.str_replace('-', '', $date).'-';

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
