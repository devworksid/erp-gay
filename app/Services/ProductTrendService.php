<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\DailyTask;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tren penjualan produk: terjual N hari terakhir vs N hari sebelumnya.
 *
 * Terjual = jumlah order_items dari order TERVERIFIKASI, periode berdasarkan orders.order_date
 * (aturan sama dengan MasterDashboardService::ordersInPeriod()). quantity dalam satuan jual produk.
 */
class ProductTrendService
{
    /** Perubahan di bawah ini (dalam persen, mutlak) dianggap stabil. */
    public const STABLE_THRESHOLD = 5;

    /** @var array<string, mixed> cache per request */
    private array $cache = [];

    /**
     * Query jumlah terjual per produk dalam rentang tanggal (inklusif) dan area.
     * Kolom hasil: product_id, qty. Bisa dipakai joinSub() untuk urutan.
     */
    public function soldQuery(CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null): Builder
    {
        return MasterDashboardService::ordersInPeriod($from, $to, MasterDashboardService::normalizeAreas($areaId))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->groupBy('oi.product_id')
            ->select('oi.product_id', DB::raw('SUM(oi.quantity) as qty'));
    }

    /**
     * Jumlah terjual per produk: Collection [product_id => qty].
     *
     * @return Collection<int, int>
     */
    public function sold(CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null): Collection
    {
        return $this->soldQuery($from, $to, $areaId)->pluck('qty', 'product_id')->map(fn ($qty) => (int) $qty);
    }

    /**
     * Terjual periode ini vs periode sebelumnya + tren, per produk yang punya penjualan.
     *
     * @return Collection<int, array{current: int, previous: int, trend: string, percent: ?int}>
     *         key = product_id; trend: naik | turun | stabil; percent null bila sebelumnya 0.
     */
    public function ranking(int $days = 30, int|array|null $areaId = null): Collection
    {
        $key = "ranking:{$days}:".(is_array($areaId) ? implode(',', $areaId) : $areaId);

        return $this->cache[$key] ??= (function () use ($days, $areaId) {
            [$from, $to, $prevFrom, $prevTo] = $this->periods($days);
            $current = $this->sold($from, $to, $areaId);
            $previous = $this->sold($prevFrom, $prevTo, $areaId);

            return $current->keys()->merge($previous->keys())->unique()
                ->mapWithKeys(fn ($id) => [$id => self::trend((int) ($current[$id] ?? 0), (int) ($previous[$id] ?? 0))])
                ->sortByDesc('current');
        })();
    }

    /**
     * @return array{current: int, previous: int, trend: string, percent: ?int}
     */
    public static function trend(int $current, int $previous): array
    {
        if ($previous === 0) {
            return ['current' => $current, 'previous' => 0, 'trend' => $current > 0 ? 'naik' : 'stabil', 'percent' => null];
        }

        $percent = (int) round(($current - $previous) / $previous * 100);

        return [
            'current' => $current,
            'previous' => $previous,
            'trend' => match (true) {
                $percent >= self::STABLE_THRESHOLD => 'naik',
                $percent <= -self::STABLE_THRESHOLD => 'turun',
                default => 'stabil',
            },
            'percent' => $percent,
        ];
    }

    /** Sudah ada order terverifikasi? (halaman produk menampilkan kolom tren bila ya). */
    public function hasData(): bool
    {
        return $this->cache['has'] ??= Order::query()->where('status', OrderStatus::Terverifikasi->value)->exists();
    }

    /**
     * [awal, akhir, awal sebelumnya, akhir sebelumnya], "hari ini" WIB.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    public function periods(int $days = 30): array
    {
        $to = CarbonImmutable::parse(DailyTask::today());
        $from = $to->subDays($days - 1);

        return [$from, $to, $from->subDays($days), $from->subDay()];
    }

    /**
     * Label tren untuk tampilan: ['text' => '+12%', 'label' => 'Naik', 'class' => ...].
     *
     * @param  array{trend: string, percent: ?int}|null  $row
     * @return array{label: string, text: string, class: string}|null
     */
    public static function present(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }

        $text = $row['percent'] === null ? '' : ($row['percent'] > 0 ? '+' : '').$row['percent'].'%';

        return match ($row['trend']) {
            'naik' => ['label' => 'Naik', 'text' => $text ?: 'baru', 'class' => 'text-emerald-700 dark:text-emerald-400'],
            'turun' => ['label' => 'Turun', 'text' => $text, 'class' => 'text-red-700 dark:text-red-400'],
            default => ['label' => 'Stabil', 'text' => $text, 'class' => 'text-slate-500 dark:text-slate-400'],
        };
    }
}
