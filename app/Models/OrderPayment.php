<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ConsignmentPaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Pembayaran order dari outlet (ORP-YYYYMMDD-0001).
 * Dicatat oleh ASM dan langsung sah (tidak perlu validasi).
 * Bukti (foto/pdf) di disk privat, ditampilkan lewat route terproteksi.
 */
class OrderPayment extends Model
{
    use HasFactory;

    public const NUMBER_PREFIX = 'ORP';

    /** Relasi untuk halaman detail pembayaran. */
    public const DETAIL_RELATIONS = [
        'order:id,number,outlet_id,area_id,total,paid_amount,order_date',
        'outlet:id,code,name,address,area_id,deleted_at',
        'area:id,name',
        'creator:id,name,deleted_at',
    ];

    protected $fillable = [
        'number',
        'order_id',
        'outlet_id',
        'area_id',
        'created_by',
        'amount',
        'paid_at',
        'method',
        'proof_path',
        'notes',
    ];

    protected $attributes = [
        'amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => DateOnly::class,
            'method' => ConsignmentPaymentMethod::class,
        ];
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    protected function methodLabel(): Attribute
    {
        return Attribute::get(fn () => $this->method?->label() ?? '-');
    }

    /** URL bukti pembayaran (route terproteksi), null bila tidak ada. */
    protected function proofUrl(): Attribute
    {
        return Attribute::get(fn () => $this->proof_path ? route('asm.kasir.payment-proof', $this->id) : null);
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    public function scopeForOrder(Builder $query, int|string $orderId): void
    {
        $query->where('order_id', $orderId);
    }

    public function scopeForOutlet(Builder $query, int|string $outletId): void
    {
        $query->where('outlet_id', $outletId);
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

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /**
     * Generate nomor pembayaran berikutnya untuk tanggal tertentu.
     * Format: ORP-YYYYMMDD-0001 (berurutan per hari).
     */
    public static function nextNumber(string $date): string
    {
        return DB::transaction(function () use ($date) {
            $dateKey = str_replace('-', '', $date); // 20261127
            $prefix = self::NUMBER_PREFIX.'-'.$dateKey.'-';

            $last = static::where('number', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('number')
                ->value('number');

            $sequence = $last ? (int) substr($last, strlen($prefix)) : 0;

            return $prefix.str_pad((string) ($sequence + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
