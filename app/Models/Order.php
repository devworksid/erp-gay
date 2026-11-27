<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Order outlet. Dibuat oleh ASM/Sales, diverifikasi oleh ASM.
 * 
 * Nomor order format SO-YYYYMMDD-0001 (berurutan per hari).
 * ASM: order langsung terverifikasi saat dibuat.
 * Sales: order menunggu verifikasi ASM.
 */
class Order extends Model
{
    use HasFactory;

    public const NUMBER_PREFIX = 'SO-';
    public const TIMEZONE = 'Asia/Jakarta';

    /** Relasi untuk halaman detail order (partial orders._detail, ASM & master). */
    public const DETAIL_RELATIONS = [
        'outlet:id,code,name,address,area_id,deleted_at',
        'area:id,name',
        'items.product:id,sku,name,deleted_at',
        'visit:id,user_id,status,check_in_at',
        'creator:id,name,role,deleted_at',
        'verifier:id,name,deleted_at',
        'canceller:id,name,deleted_at',
    ];

    protected $fillable = [
        'number',
        'outlet_id',
        'area_id',
        'visit_id',
        'created_by',
        'source',
        'order_date',
        'status',
        'subtotal',
        'total',
        'notes',
        'verified_by',
        'verified_at',
        'rejection_note',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
        'payment_status',
        'paid_amount',
    ];

    protected $attributes = [
        'status' => 'menunggu_verifikasi',
        'subtotal' => 0,
        'total' => 0,
        'payment_status' => 'belum_bayar',
        'paid_amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'source' => OrderSource::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'order_date' => DateOnly::class, // tanggal saja, disimpan "Y-m-d" (perbandingan periode)
            'subtotal' => 'integer',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'verified_at' => 'datetime',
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

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->status?->label() ?? '-');
    }

    protected function sourceLabel(): Attribute
    {
        return Attribute::get(fn () => $this->source?->label() ?? '-');
    }

    protected function paymentStatusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->payment_status?->label() ?? '-');
    }

    /**
     * Format Rupiah.
     */
    public static function rupiah(int|float|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    /**
     * Jam (WIB) "08.15".
     */
    public static function clock(?\DateTimeInterface $at): ?string
    {
        return $at ? CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('H.i') : null;
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    /**
     * Order yang sudah terverifikasi.
     */
    public function scopeVerified(Builder $query): void
    {
        $query->where('status', OrderStatus::Terverifikasi->value);
    }

    /**
     * Order dalam periode tertentu (berdasarkan order_date).
     * 
     * @param string|null $start Format Y-m-d atau null (tidak dibatasi awal)
     * @param string|null $end Format Y-m-d atau null (tidak dibatasi akhir)
     */
    public function scopeInPeriod(Builder $query, ?string $start = null, ?string $end = null): void
    {
        if ($start !== null) {
            $query->where('order_date', '>=', $start);
        }
        if ($end !== null) {
            $query->where('order_date', '<=', $end);
        }
    }

    /**
     * Order di area tertentu.
     */
    public function scopeForArea(Builder $query, int|string|array $areaId): void
    {
        if (is_array($areaId)) {
            $query->whereIn($query->qualifyColumn('area_id'), $areaId);
        } else {
            $query->where($query->qualifyColumn('area_id'), $areaId);
        }
    }

    /**
     * Order milik user tertentu (created_by).
     */
    public function scopeCreatedBy(Builder $query, int|string $userId): void
    {
        $query->where('created_by', $userId);
    }

    /**
     * Cari di nomor order atau nama outlet.
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('number', 'like', $like)
              ->orWhereHas('outlet', fn (Builder $sub) => 
                  $sub->where('name', 'like', $like)->orWhere('code', 'like', $like)
              );
        });
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /**
     * Generate nomor order berikutnya untuk tanggal tertentu.
     * Format: SO-YYYYMMDD-0001 (berurutan per hari).
     */
    public static function nextNumber(string $date): string
    {
        return DB::transaction(function () use ($date) {
            $dateKey = str_replace('-', '', $date); // 20261126
            $prefix = self::NUMBER_PREFIX.$dateKey.'-';

            $last = static::where('number', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('number')
                ->value('number');

            $sequence = $last ? (int) substr($last, strlen($prefix)) : 0;

            return $prefix.str_pad((string) ($sequence + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
