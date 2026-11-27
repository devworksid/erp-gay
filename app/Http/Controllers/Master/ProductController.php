<?php

namespace App\Http\Controllers\Master;

use App\Enums\ProductApprovalStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockRequest;
use App\Services\ProductTrendService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Produk (role master): pantau SKU, stok per area, dan tren penjualan. READ-ONLY.
 * Input SKU & stok (Logistik) serta approval (Master) dibuat terpisah nanti.
 */
class ProductController extends Controller
{
    public const PER_PAGE = 15;

    public const TREND_DAYS = 30;

    public const SORTS = [
        'name' => 'Nama A–Z',
        'stock_asc' => 'Stok terendah',
        'best' => 'Terlaris',
        'worst' => 'Paling tidak laku',
    ];

    public function __construct(private readonly ProductTrendService $trends)
    {
    }

    public function index(Request $request): View
    {
        $hasTrend = $this->trends->hasData();
        $filters = $this->filters($request, $hasTrend);
        $areaId = $filters['area'] === '' ? null : (int) $filters['area'];

        $query = Product::query()
            ->withStockQuantity($areaId)
            ->search($filters['q'])
            ->when($filters['category'] !== '', fn (Builder $q) => $q->category($filters['category']))
            ->when($filters['stock'] !== '', fn (Builder $q) => $q->stockStatus($filters['stock'], $areaId))
            ->when($filters['approval'] !== 'semua', fn (Builder $q) => $q->where('products.approval_status', $filters['approval']))
            ->when($filters['aktif'] !== '', fn (Builder $q) => $q->where('products.is_active', $filters['aktif'] === 'aktif'));

        match ($filters['sort']) {
            'stock_asc' => $query->orderBy('stock_qty')->orderBy('products.name'),
            'best', 'worst' => $this->orderBySold($query, $filters['sort'], $areaId),
            default => $query->orderBy('products.name'),
        };

        $products = $query->orderBy('products.id')->paginate(self::PER_PAGE)->withQueryString();

        // Semua area: status = terburuk di area aktif -> butuh stok per area (1 query untuk 1 halaman).
        $activeAreaIds = Area::where('is_active', true)->pluck('id')->all();
        if ($areaId === null) {
            $products->getCollection()->load('stocks:id,product_id,area_id,quantity');
        }

        return view('master.products.index', [
            'products'      => $products,
            'filters'       => $filters,
            'areaId'        => $areaId,
            'activeAreaIds' => $activeAreaIds,
            'stats'         => $this->stats($areaId),
            'hasTrend'      => $hasTrend,
            'ranking'       => $this->trends->ranking(self::TREND_DAYS, $areaId),
            'trendCard'     => $hasTrend ? $this->trendCard($areaId) : null,
            'totalProducts' => Product::count(),
            'categories'    => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'areaOptions'   => Area::orderBy('name')->get(['id', 'name']),
            'sorts'         => self::SORTS,
        ]);
    }

    public function show(Product $product): View
    {
        $product->load([
            'stocks:id,product_id,area_id,quantity,updated_at',
            'creator:id,name,username',
            'approver:id,name,username',
        ]);

        // Semua area aktif + area lain yang punya baris stok (mis. area sudah nonaktif).
        $stockByArea = $product->stocks->keyBy('area_id');
        $areas = Area::query()
            ->where('is_active', true)
            ->orWhereIn('id', $stockByArea->keys())
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $stockRows = $areas->map(function (Area $area) use ($stockByArea, $product) {
            $stock = $stockByArea->get($area->id);
            $quantity = (int) ($stock?->quantity ?? 0);

            return [
                'area' => $area,
                'quantity' => $quantity,
                'status' => StockStatus::for($quantity, (int) $product->min_stock),
                'updated_at' => $stock?->updated_at,
            ];
        });

        $movements = $product->movements()
            ->with(['area:id,name', 'creator:id,name,username'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $hasTrend = $this->trends->hasData();

        return view('master.products.show', [
            'product'   => $product,
            'summary'   => $product->stockSummary(Area::where('is_active', true)->pluck('id')->all()),
            'stockRows' => $stockRows,
            'movements' => $movements,
            // Pengajuan stok menunggu approval untuk produk ini, per jenis.
            'pendingStockRequests' => StockRequest::query()->pending()->where('product_id', $product->id)
                ->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type')->map(fn ($n) => (int) $n),
            'hasTrend'  => $hasTrend,
            'trend'     => $hasTrend
                ? ($this->trends->ranking(self::TREND_DAYS)->get($product->id) ?? ProductTrendService::trend(0, 0))
                : null,
            // 10 order terverifikasi terakhir yang berisi produk ini.
            'recentOrders' => OrderItem::query()
                ->where('product_id', $product->id)
                ->whereHas('order', fn (Builder $q) => $q->verified())
                ->with('order:id,number,order_date,outlet_id', 'order.outlet:id,code,name,deleted_at')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->orderByDesc('orders.order_date')
                ->orderByDesc('orders.id')
                ->limit(10)
                ->get(['order_items.*']),
        ]);
    }

    /**
     * Statistik kartu (mengikuti filter area). Stok menipis/habis: SKU aktif (approved + aktif).
     *
     * @return array{active: int, categories: int, low: int, out: int, pending: int}
     */
    private function stats(?int $areaId): array
    {
        $active = fn () => Product::query()->approved()->active();

        return [
            'active'     => $active()->count(),
            'categories' => $active()->whereNotNull('category')->distinct()->count('category'),
            'low'        => $active()->lowStock($areaId)->count(),
            'out'        => $active()->outOfStock($areaId)->count(),
            'pending'    => Product::query()->where('approval_status', ProductApprovalStatus::Pending->value)->count(),
        ];
    }

    /**
     * 5 terlaris & 5 paling tidak laku (SKU aktif), dari ProductTrendService.
     *
     * @return array{best: Collection, worst: Collection}
     */
    private function trendCard(?int $areaId): array
    {
        $ranking = $this->trends->ranking(self::TREND_DAYS, $areaId);
        $products = Product::query()->approved()->active()->get(['id', 'sku', 'name', 'unit', 'unit_content']);

        $rows = $products->map(fn (Product $p) => [
            'product' => $p,
            'trend' => $ranking->get($p->id) ?? ProductTrendService::trend(0, 0),
        ]);

        return [
            'best' => $rows->filter(fn ($r) => $r['trend']['current'] > 0)
                ->sortByDesc(fn ($r) => $r['trend']['current'])->take(5)->values(),
            'worst' => $rows->sortBy([
                fn ($a, $b) => $a['trend']['current'] <=> $b['trend']['current'],
                fn ($a, $b) => strcasecmp($a['product']->name, $b['product']->name),
            ])->take(5)->values(),
        ];
    }

    private function orderBySold(Builder $query, string $sort, ?int $areaId): void
    {
        [$from, $to] = $this->trends->periods(self::TREND_DAYS);
        $sold = $this->trends->soldQuery($from, $to, $areaId);

        $query->leftJoinSub($sold, 'sold', 'sold.product_id', '=', 'products.id')
            ->orderByRaw('COALESCE(sold.qty, 0) '.($sort === 'best' ? 'DESC' : 'ASC'))
            ->orderBy('products.name');
    }

    /**
     * @return array{q: string, category: string, area: string, stock: string, approval: string, aktif: string, sort: string}
     */
    private function filters(Request $request, bool $hasTrend): array
    {
        $get = fn (string $key, string $default = '') => (string) $request->query($key, $default);
        $approval = $get('approval', ProductApprovalStatus::Approved->value);
        $sort = $get('sort', 'name');
        $area = $get('area');
        $aktif = $get('aktif');

        return [
            'q'        => trim(mb_substr($get('q'), 0, 100)),
            'category' => mb_substr(trim($get('category')), 0, 50),
            'area'     => ctype_digit($area) ? $area : '',
            'stock'    => in_array($get('stock'), StockStatus::values(), true) ? $get('stock') : '',
            'approval' => in_array($approval, [...ProductApprovalStatus::values(), 'semua'], true) ? $approval : ProductApprovalStatus::Approved->value,
            'aktif'    => in_array($aktif, ['aktif', 'nonaktif'], true) ? $aktif : '',
            // Urutan Terlaris / Paling tidak laku hanya bila ada data tren.
            'sort'     => array_key_exists($sort, self::SORTS) && ($hasTrend || ! in_array($sort, ['best', 'worst'], true)) ? $sort : 'name',
        ];
    }
}
