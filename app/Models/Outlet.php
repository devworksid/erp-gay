<?php

namespace App\Models;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\OutletType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Outlet (toko pelanggan). Satu outlet masuk ke satu area.
 *
 * - Kode OUT-0001 dibuat otomatis saat creating dan tidak bisa diubah.
 *   Kode outlet yang sudah dihapus (soft delete) tetap dianggap terpakai.
 * - Status order (belum order / NOO / ROO) terpisah dari status aktif.
 *   Logika status ada di OutletOrderStatus + recordOrder(); modul order nanti
 *   cukup memanggil $outlet->recordOrder($tanggalOrder).
 */
class Outlet extends Model
{
    /** @use HasFactory<\Database\Factories\OutletFactory> */
    use HasFactory, SoftDeletes;

    public const CODE_PREFIX = 'OUT-';

    public const CODE_PAD = 4;

    /** Folder foto di disk public (storage/app/public/outlets). */
    public const PHOTO_DIR = 'outlets';

    protected $fillable = [
        'name',
        'owner_name',
        'phone',
        'type',
        'area_id',
        'address',
        'latitude',
        'longitude',
        'location_updated_by',
        'location_updated_at',
        'order_status',
        'order_count',
        'first_order_at',
        'last_order_at',
        'is_active',
        'notes',
        'photo_path',
        'created_by',
    ];

    /**
     * Nilai default model baru (sama dengan default kolom di database).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'toko',
        'order_status' => 'belum_order',
        'order_count' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'type' => OutletType::class,
            'order_status' => OutletOrderStatus::class,
            'order_count' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'first_order_at' => 'datetime',
            'last_order_at' => 'datetime',
            'location_updated_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Outlet $outlet) {
            $outlet->code = static::nextCode();
        });

        // Kode tidak bisa diubah setelah dibuat.
        static::updating(function (Outlet $outlet) {
            if ($outlet->isDirty('code')) {
                $outlet->code = $outlet->getOriginal('code');
            }
        });
    }

    /**
     * Kode berikutnya, mis. "OUT-0013". Nomor terakhir diambil dari semua outlet
     * termasuk yang terhapus, di dalam transaksi dengan lock. Bila pemanggil sudah
     * membuka transaksi (mis. controller), lock bertahan sampai insert selesai.
     * Kolom code juga unik di database sebagai pengaman terakhir.
     */
    public static function nextCode(): string
    {
        return DB::transaction(function () {
            $last = static::withTrashed()
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('code');

            $number = $last ? (int) substr($last, strlen(self::CODE_PREFIX)) : 0;

            return self::CODE_PREFIX.str_pad((string) ($number + 1), self::CODE_PAD, '0', STR_PAD_LEFT);
        });
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Task kunjungan harian ke outlet ini.
     */
    public function dailyTasks(): HasMany
    {
        return $this->hasMany(DailyTask::class);
    }

    /**
     * Kunjungan (check-in) ke outlet ini.
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    /**
     * Order dari outlet ini.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Sisa barang titipan di outlet ini (satu baris per produk).
     */
    public function consignmentStocks(): HasMany
    {
        return $this->hasMany(ConsignmentStock::class);
    }

    /**
     * Piutang konsinyasi: total lapor tervalidasi − pembayaran tervalidasi.
     * Dipakai oleh modul pembayaran/laporan (langkah 2 & 3).
     */
    protected function consignmentReceivable(): Attribute
    {
        return Attribute::get(function () {
            if (array_key_exists('consignment_receivable', $this->attributes)) {
                return (int) $this->attributes['consignment_receivable'];
            }

            $billed = (int) ConsignmentDocument::query()
                ->where('outlet_id', $this->id)
                ->where('type', ConsignmentDocumentType::Lapor->value)
                ->where('status', ConsignmentStatus::Tervalidasi->value)
                ->sum('total');

            $paid = (int) ConsignmentPayment::query()
                ->where('outlet_id', $this->id)
                ->where('status', ConsignmentStatus::Tervalidasi->value)
                ->sum('amount');

            return $billed - $paid;
        });
    }

    /**
     * Akun yang menambahkan outlet ini.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Akun yang terakhir mengubah titik lokasi (Tagging Map).
     */
    public function locationUpdater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'location_updated_by')->withTrashed();
    }

    // ------------------------------------------------------------------
    // Status order
    // ------------------------------------------------------------------

    /**
     * Catat satu order outlet: order_count +1, isi first_order_at (jika kosong) dan
     * last_order_at, lalu atur status (1 -> NOO, >= 2 -> ROO). Disimpan langsung.
     *
     * Belum dipanggil di mana pun; disiapkan untuk modul order.
     */
    public function recordOrder(\DateTimeInterface $at): static
    {
        $at = Carbon::instance($at);

        $this->order_count = (int) $this->order_count + 1;
        $this->first_order_at ??= $at;

        if ($this->last_order_at === null || $at->greaterThan($this->last_order_at)) {
            $this->last_order_at = $at;
        }
        if ($at->lessThan($this->first_order_at)) {
            $this->first_order_at = $at;
        }

        $this->order_status = OutletOrderStatus::fromOrderCount($this->order_count);
        $this->save();

        return $this;
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    protected function hasLocation(): Attribute
    {
        return Attribute::get(fn () => $this->latitude !== null && $this->longitude !== null);
    }

    protected function orderStatusLabel(): Attribute
    {
        return Attribute::get(fn () => $this->order_status?->label() ?? '-');
    }

    protected function typeLabel(): Attribute
    {
        return Attribute::get(fn () => $this->type?->label() ?? '-');
    }

    /**
     * URL foto di disk public, atau null bila belum ada foto / file-nya tidak ditemukan
     * (view lalu menampilkan kotak huruf awal, bukan gambar rusak).
     * URL memakai APP_URL: pastikan sama dengan alamat yang dibuka di browser.
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(function () {
            if (blank($this->photo_path)) {
                return null;
            }

            $disk = Storage::disk('public');

            return $disk->exists($this->photo_path) ? $disk->url($this->photo_path) : null;
        });
    }

    /**
     * EC (Effective Call): status NOO atau ROO.
     */
    protected function isEffectiveCall(): Attribute
    {
        return Attribute::get(fn () => (bool) $this->order_status?->isEffectiveCall());
    }

    /**
     * Huruf awal nama untuk kotak pengganti foto.
     */
    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->name), 0, 1)) ?: '?';
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeInArea(Builder $query, int|string $areaId): void
    {
        $query->where('area_id', $areaId);
    }

    public function scopeWithoutLocation(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('latitude')->orWhereNull('longitude'));
    }

    public function scopeNoo(Builder $query): void
    {
        $query->where('order_status', OutletOrderStatus::Noo->value);
    }

    public function scopeRoo(Builder $query): void
    {
        $query->where('order_status', OutletOrderStatus::Roo->value);
    }

    public function scopeNotOrdered(Builder $query): void
    {
        $query->where('order_status', OutletOrderStatus::BelumOrder->value);
    }

    /**
     * EC (Effective Call) = NOO + ROO.
     */
    public function scopeEffectiveCall(Builder $query): void
    {
        $query->whereIn('order_status', OutletOrderStatus::effectiveCallValues());
    }

    /**
     * Cari di nama, kode, pemilik, no HP, dan alamat.
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $q) => $q
            ->where('name', 'like', $like)
            ->orWhere('code', 'like', $like)
            ->orWhere('owner_name', 'like', $like)
            ->orWhere('phone', 'like', $like)
            ->orWhere('address', 'like', $like));
    }
}
