<?php

namespace App\Models;

use App\Enums\ProductApprovalStatus;
use App\Enums\ProductUnit;
use App\Enums\StockStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Produk (SKU). Diajukan Logistik, berlaku setelah disetujui Master.
 * Stok disimpan per area di product_stocks dan HANYA diubah lewat App\Services\StockService.
 *
 * Status stok (Habis/Menipis/Aman) dibanding min_stock (berlaku per area):
 * - satu area : dari stok area itu (tanpa baris stok = 0 = Habis);
 * - semua area: status TERBURUK di antara area aktif (Habis bila ada area aktif yang habis,
 *               Menipis bila ada yang menipis). Angka yang ditampilkan tetap total.
 */
class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, SoftDeletes;

    public const SKU_PREFIX = 'PRD-';

    public const SKU_PAD = 4;

    public const PHOTO_DIR = 'products';

    protected $fillable = [
        'sku',
        'name',
        'category',
        'unit',
        'unit_content',
        'barcode',
        'selling_price',
        'min_stock',
        'description',
        'photo_path',
        'is_active',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_note',
        'created_by',
    ];

    protected $attributes = [
        'unit' => 'pcs',
        'min_stock' => 0,
        'selling_price' => 0,
        'is_active' => true,
        'approval_status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'unit' => ProductUnit::class,
            'approval_status' => ProductApprovalStatus::class,
            'unit_content' => 'integer',
            'selling_price' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (blank($product->sku)) {
                $product->sku = static::nextSku();
            }
        });
    }

    /**
     * SKU otomatis berikutnya, mis. "PRD-0019". Nomor diambil dari SKU berformat PRD-
     * terakhir (termasuk yang terhapus); bila sudah dipakai (SKU manual), naik terus.
     */
    public static function nextSku(): string
    {
        return DB::transaction(function () {
            $last = static::withTrashed()
                ->where('sku', 'like', self::SKU_PREFIX.'%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('sku');

            $number = $last ? (int) substr($last, strlen(self::SKU_PREFIX)) : 0;

            do {
                $sku = self::SKU_PREFIX.str_pad((string) ++$number, self::SKU_PAD, '0', STR_PAD_LEFT);
            } while (static::withTrashed()->where('sku', $sku)->exists());

            return $sku;
        });
    }

    public static function rupiah(int|float|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    /**
     * Total stok semua area. Memakai kolom hasil query (stock_qty / stock_total) bila ada,
     * lalu relasi stocks yang sudah dimuat, terakhir query ringan.
     */
    protected function totalStock(): Attribute
    {
        return Attribute::get(function () {
            if (array_key_exists('stock_total', $this->attributes)) {
                return (int) $this->attributes['stock_total'];
            }
            if ($this->relationLoaded('stocks')) {
                return (int) $this->stocks->sum('quantity');
            }

            return (int) $this->stocks()->sum('quantity');
        });
    }

    /**
     * Status stok di satu area, atau status terburuk di semua area aktif bila $areaId null.
     */
    public function stockStatusFor(?int $areaId = null): StockStatus
    {
        if ($areaId === null) {
            return $this->stockSummary(Area::where('is_active', true)->pluck('id')->all())['status'];
        }

        $quantity = $this->relationLoaded('stocks')
            ? (int) $this->stocks->firstWhere('area_id', $areaId)?->quantity
            : (int) $this->stocks()->where('area_id', $areaId)->value('quantity');

        return StockStatus::for($quantity, (int) $this->min_stock);
    }

    /**
     * Status terburuk di area-area yang diberikan + jumlah area dengan status itu.
     * Pakai relasi stocks yang sudah dimuat (eager load) agar tanpa query tambahan.
     *
     * @param  list<int>  $areaIds  biasanya semua area aktif
     * @return array{status: StockStatus, areas: int}
     */
    public function stockSummary(array $areaIds): array
    {
        $stocks = $this->relationLoaded('stocks') ? $this->stocks : $this->stocks()->get(['area_id', 'quantity']);
        $byArea = $stocks->pluck('quantity', 'area_id');

        $statuses = collect($areaIds)->map(fn ($id) => StockStatus::for((int) ($byArea[$id] ?? 0), (int) $this->min_stock));

        foreach ([StockStatus::Habis, StockStatus::Menipis] as $worst) {
            $count = $statuses->filter(fn (StockStatus $s) => $s === $worst)->count();
            if ($count > 0) {
                return ['status' => $worst, 'areas' => $count];
            }
        }

        return ['status' => StockStatus::Aman, 'areas' => $statuses->count()];
    }

    /** Contoh: "Dus isi 24", "Pcs". */
    protected function unitLabel(): Attribute
    {
        return Attribute::get(function () {
            $label = $this->unit?->label() ?? '-';

            return $this->unit_content && $this->unit !== ProductUnit::Pcs
                ? "{$label} isi {$this->unit_content}"
                : $label;
        });
    }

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

    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->name), 0, 1)) ?: '?';
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    public function scopeApproved(Builder $query): void
    {
        $query->where($query->qualifyColumn('approval_status'), ProductApprovalStatus::Approved->value);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /** Cari di SKU, nama, dan barcode. */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $q) => $q
            ->where('sku', 'like', $like)
            ->orWhere('name', 'like', $like)
            ->orWhere('barcode', 'like', $like));
    }

    public function scopeCategory(Builder $query, string $category): void
    {
        $query->where($query->qualifyColumn('category'), $category);
    }

    /**
     * Ekspresi SQL stok (satu area, atau total semua area). Produk tanpa baris stok = 0.
     */
    public static function stockExpression(?int $areaId = null): Expression
    {
        $area = $areaId === null ? '' : ' AND ps.area_id = '.(int) $areaId;

        return DB::raw("COALESCE((SELECT SUM(ps.quantity) FROM product_stocks ps WHERE ps.product_id = products.id{$area}), 0)");
    }

    /** Menipis: 0 < stok <= stok minimum. */
    public function scopeLowStock(Builder $query, ?int $areaId = null): void
    {
        $query->stockStatus(StockStatus::Menipis, $areaId);
    }

    /** Habis: stok <= 0. */
    public function scopeOutOfStock(Builder $query, ?int $areaId = null): void
    {
        $query->stockStatus(StockStatus::Habis, $areaId);
    }

    /**
     * Filter status stok, aturan sama dengan StockStatus::for() / stockSummary().
     * Satu area: stok area itu. Semua area ($areaId null): status terburuk di area aktif.
     */
    public function scopeStockStatus(Builder $query, StockStatus|string $status, ?int $areaId = null): void
    {
        $status = $status instanceof StockStatus ? $status : StockStatus::from($status);

        if ($areaId !== null) {
            $stock = self::stockExpression($areaId)->getValue($query->getGrammar());

            match ($status) {
                StockStatus::Habis => $query->whereRaw("{$stock} <= 0"),
                StockStatus::Menipis => $query->whereRaw("{$stock} > 0")->whereRaw("{$stock} <= products.min_stock"),
                StockStatus::Aman => $query->whereRaw("{$stock} > products.min_stock")->whereRaw("{$stock} > 0"),
            };

            return;
        }

        // Stok satu area aktif (a) untuk produk ini; tanpa baris stok = 0.
        $areaStock = 'COALESCE((SELECT ps.quantity FROM product_stocks ps WHERE ps.product_id = products.id AND ps.area_id = a.id), 0)';
        $anyOut = "EXISTS (SELECT 1 FROM areas a WHERE a.is_active = 1 AND {$areaStock} <= 0)";
        $anyLow = "EXISTS (SELECT 1 FROM areas a WHERE a.is_active = 1 AND {$areaStock} > 0 AND {$areaStock} <= products.min_stock)";

        match ($status) {
            StockStatus::Habis => $query->whereRaw($anyOut),
            StockStatus::Menipis => $query->whereRaw("NOT {$anyOut}")->whereRaw($anyLow),
            StockStatus::Aman => $query->whereRaw("NOT {$anyOut}")->whereRaw("NOT {$anyLow}"),
        };
    }

    /**
     * Tambahkan kolom stock_qty (stok area terpilih / total) ke hasil query.
     */
    public function scopeWithStockQuantity(Builder $query, ?int $areaId = null): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }
        // selectRaw (bukan addSelect([alias => Expression]): alias hanya dipakai untuk subquery Builder).
        $query->selectRaw(self::stockExpression($areaId)->getValue($query->getGrammar()).' as stock_qty');
    }
}
