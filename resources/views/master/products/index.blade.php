@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $products Dikirim controller (->paginate()->withQueryString()). */
    use App\Enums\ProductApprovalStatus;
    use App\Enums\StockStatus;
    use App\Models\Product;
    use App\Services\ProductTrendService;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardLink = $card.' block p-5 transition-colors hover:border-blue-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:hover:border-slate-700 dark:hover:bg-slate-800/60 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $cardActive = 'border-blue-700 dark:border-blue-500';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionLink = 'inline-flex min-h-[44px] items-center text-sm '.$link.' md:min-h-0';

    $hasFilters = $filters['q'] !== '' || $filters['category'] !== '' || $filters['area'] !== ''
        || $filters['stock'] !== '' || $filters['aktif'] !== '' || $filters['approval'] !== ProductApprovalStatus::Approved->value;

    // Kartu statistik: klik = terapkan filter (area terpilih tetap dibawa).
    $statUrl = fn (array $params) => route('master.products.index', array_filter(['area' => $filters['area']]) + $params);

    // Status "Menunggu" -> link ke halaman tinjau di Approval.
    $reviewUrl = fn (Product $p) => $p->approval_status === ProductApprovalStatus::Pending
        ? route('master.approvals.show', ['product_sku', $p->id])
        : null;
    $reviewLink = 'rounded hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500';

    // Status produk: Aktif/Nonaktif bila disetujui, selain itu status approval.
    $statusOf = function (Product $p) {
        if ($p->approval_status !== ProductApprovalStatus::Approved) {
            return [$p->approval_status->label(), $p->approval_status->textClass()];
        }

        return $p->is_active
            ? ['Aktif', 'text-emerald-700 dark:text-emerald-400']
            : ['Nonaktif', 'text-red-700 dark:text-red-400'];
    };
    // Status stok baris: area terpilih, atau status terburuk di area aktif ("di N area").
    $stockOf = function (Product $p) use ($areaId, $activeAreaIds) {
        if ($areaId !== null) {
            return [StockStatus::for((int) $p->stock_qty, (int) $p->min_stock), null];
        }
        $summary = $p->stockSummary($activeAreaIds);

        return [$summary['status'], $summary['status'] === StockStatus::Aman ? null : 'di '.$summary['areas'].' area'];
    };
    $soldOf = fn (Product $p) => $hasTrend ? $num((int) ($ranking->get($p->id)['current'] ?? 0)) : '-';
    $trendOf = fn (Product $p) => $hasTrend ? ProductTrendService::present($ranking->get($p->id) ?? ProductTrendService::trend(0, 0)) : null;
@endphp

<x-master-layout title="Produk" :flash="false">
    {{-- 1. Header band --}}
    <x-page-header label="PRODUK" title="Produk" subtitle="Pantau SKU, stok per area, dan tren penjualan.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400">Produk ditambahkan oleh Logistik dan disetujui Master.</p>
    </x-page-header>

    {{-- 2. Kartu statistik (mengikuti filter area), menimpa header band --}}
    <x-page-overlap>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <a href="{{ $statUrl(['approval' => 'approved', 'aktif' => 'aktif']) }}"
               @class([$cardLink, $cardActive => $filters['aktif'] === 'aktif' && $filters['approval'] === 'approved' && $filters['stock'] === ''])>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">SKU aktif</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['active']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $num($stats['categories']) }} kategori</p>
            </a>
            <a href="{{ $statUrl(['approval' => 'approved', 'aktif' => 'aktif', 'stock' => 'menipis']) }}"
               @class([$cardLink, $cardActive => $filters['stock'] === 'menipis'])>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Stok menipis</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['low']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Di bawah stok minimum</p>
            </a>
            <a href="{{ $statUrl(['approval' => 'approved', 'aktif' => 'aktif', 'stock' => 'habis']) }}"
               @class([$cardLink, $cardActive => $filters['stock'] === 'habis'])>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Stok habis</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['out']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Perlu diisi ulang</p>
            </a>
            {{-- Ke kotak masuk Approval, filter jenis SKU baru. --}}
            <a href="{{ route('master.approvals.index', ['jenis' => 'product_sku']) }}"
               @class([$cardLink, $cardActive => $filters['approval'] === 'pending'])>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Menunggu approval</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-slate-700 dark:text-slate-300">{{ $num($stats['pending']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">SKU baru dari Logistik · tinjau di Approval</p>
            </a>
        </div>
    </x-page-overlap>

    {{-- 3. Tren penjualan 30 hari --}}
    <section aria-labelledby="trend-heading" class="{{ $card }} mt-6">
        <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h2 id="trend-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Tren penjualan 30 hari</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Dibanding 30 hari sebelumnya{{ $filters['area'] !== '' ? ', area terpilih' : '' }}.</p>
        </div>
        @if (! $hasTrend)
            <div class="p-5">
                <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                    Data tren muncul setelah ada order terverifikasi.
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 divide-y divide-slate-200 lg:grid-cols-2 lg:divide-x lg:divide-y-0 dark:divide-slate-800">
                @foreach (['best' => 'Terlaris', 'worst' => 'Paling tidak laku'] as $key => $title)
                    <div class="p-5">
                        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-300">{{ $title }}</h3>
                        @if ($trendCard[$key]->isEmpty())
                            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Belum ada penjualan.</p>
                        @else
                            <ol class="mt-3 space-y-3">
                                @foreach ($trendCard[$key] as $i => $row)
                                    @php $t = ProductTrendService::present($row['trend']); @endphp
                                    <li class="flex items-start gap-3 text-sm">
                                        <span class="w-5 shrink-0 tabular-nums text-slate-500 dark:text-slate-400">{{ $i + 1 }}</span>
                                        <a href="{{ route('master.products.show', $row['product']) }}" class="{{ $link }} min-w-0 flex-1 break-words">{{ $row['product']->name }}</a>
                                        <span class="shrink-0 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($row['trend']['current']) }} {{ $row['product']->unit->label() }}</span>
                                        <span class="w-20 shrink-0 text-right font-bold {{ $t['class'] }}">{{ $t['label'] }}@if ($t['text']) <span class="font-normal">{{ $t['text'] }}</span>@endif</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- 4. Kartu utama: filter + tabel --}}
    <section aria-label="Daftar produk" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('master.products.index')" label="Filter produk"
                      grid="md:grid-cols-2 lg:grid-cols-4"
                      :active="$hasFilters"
                      :summary="$totalProducts > 0 ? 'Menampilkan '.$num($products->total()).' dari '.$num($totalProducts).' produk' : null">
            <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" placeholder="SKU, nama, atau barcode" />
            <div class="min-w-0">
                <x-input-label for="filter-category" value="Kategori" />
                <x-select-input id="filter-category" name="category" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat }}" @selected($filters['category'] === $cat)>{{ $cat }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-area" value="Area stok" />
                <x-select-input id="filter-area" name="area" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua area (total)</option>
                    @foreach ($areaOptions as $opt)
                        <option value="{{ $opt->id }}" @selected($filters['area'] === (string) $opt->id)>{{ $opt->name }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-stock" value="Status stok" />
                <x-select-input id="filter-stock" name="stock" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (StockStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected($filters['stock'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-approval" value="Approval" />
                <x-select-input id="filter-approval" name="approval" class="mt-1.5 block h-11 w-full">
                    @foreach ([ProductApprovalStatus::Approved, ProductApprovalStatus::Pending, ProductApprovalStatus::Rejected] as $ap)
                        <option value="{{ $ap->value }}" @selected($filters['approval'] === $ap->value)>{{ $ap->label() }}</option>
                    @endforeach
                    <option value="semua" @selected($filters['approval'] === 'semua')>Semua</option>
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-aktif" value="Aktif" />
                <x-select-input id="filter-aktif" name="aktif" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    <option value="aktif" @selected($filters['aktif'] === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected($filters['aktif'] === 'nonaktif')>Nonaktif</option>
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-sort" value="Urutkan" />
                <x-select-input id="filter-sort" name="sort" class="mt-1.5 block h-11 w-full">
                    @foreach ($sorts as $value => $label)
                        @php $needsTrend = in_array($value, ['best', 'worst'], true); @endphp
                        <option value="{{ $value }}" @selected($filters['sort'] === $value) @disabled($needsTrend && ! $hasTrend)>
                            {{ $label }}{{ $needsTrend && ! $hasTrend ? ' (belum ada data)' : '' }}
                        </option>
                    @endforeach
                </x-select-input>
            </div>
        </x-filter-bar>

        @if ($products->isEmpty())
            <div class="px-4 py-12 text-center">
                @if ($totalProducts === 0)
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada produk.</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Produk ditambahkan oleh Logistik lewat menu Input SKU.</p>
                @else
                    <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada produk yang cocok dengan filter.</p>
                    <a href="{{ route('master.products.index') }}" class="{{ $link }} mt-2 inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Hapus filter</a>
                @endif
            </div>
        @else
            {{-- Desktop & tablet: tabel (scroll horizontal hanya di dalam kotak ini) --}}
            <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                <table class="w-full min-w-[1040px] text-left text-sm">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                            <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                            <th scope="col" class="px-3 py-3">Produk</th>
                            <th scope="col" class="px-3 py-3">Satuan</th>
                            <th scope="col" class="px-3 py-3 text-right">Harga jual</th>
                            <th scope="col" class="px-3 py-3 text-right">Stok{{ $filters['area'] !== '' ? ' area' : '' }}</th>
                            <th scope="col" class="px-3 py-3">Status stok</th>
                            <th scope="col" class="px-3 py-3 text-right">Terjual 30 hari</th>
                            <th scope="col" class="px-3 py-3">Tren</th>
                            <th scope="col" class="px-3 py-3">Status</th>
                            <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($products as $p)
                            @php
                                [$stockStatus, $stockNote] = $stockOf($p);
                                [$statusText, $statusClass] = $statusOf($p);
                                $t = $trendOf($p);
                            @endphp
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $products->firstItem() + $loop->index }}</td>
                                <td class="min-w-[14rem] px-3 py-3">
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $p->sku }}</p>
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $p->name }}</p>
                                    @if ($p->category)
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $p->category }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $p->unit_label }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ Product::rupiah($p->selling_price) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ $num((int) $p->stock_qty) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $stockStatus->textClass() }}">
                                    {{ $stockStatus->label() }}
                                    @if ($stockNote)
                                        <span class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ $stockNote }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-600 dark:text-slate-400">{{ $soldOf($p) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $t['class'] ?? 'text-slate-500 dark:text-slate-400' }}">
                                    @if ($t) {{ $t['label'] }} @if ($t['text'])<span class="font-normal">{{ $t['text'] }}</span>@endif @else - @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusClass }}">
                                    @if ($reviewUrl($p))
                                        <a href="{{ $reviewUrl($p) }}" class="{{ $reviewLink }}" title="Tinjau di Approval">{{ $statusText }}</a>
                                    @else
                                        {{ $statusText }}
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                    <a href="{{ route('master.products.show', $p) }}" class="{{ $actionLink }}" aria-label="Detail {{ $p->name }}">Detail</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: kartu ringkas --}}
            <ul class="mt-4 space-y-3 md:hidden">
                @foreach ($products as $p)
                    @php
                        [$stockStatus, $stockNote] = $stockOf($p);
                        [$statusText, $statusClass] = $statusOf($p);
                    @endphp
                    <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                        <div class="flex items-start justify-between gap-3">
                            <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $p->name }}</p>
                            <span class="shrink-0 text-right text-sm font-bold {{ $stockStatus->textClass() }}">
                                {{ $stockStatus->label() }}
                                @if ($stockNote)
                                    <span class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ $stockNote }}</span>
                                @endif
                            </span>
                        </div>
                        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $p->sku }}{{ $p->category ? ' · '.$p->category : '' }}</p>
                        <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="text-slate-500 dark:text-slate-400">Harga</dt>
                                <dd class="text-right tabular-nums text-slate-900 dark:text-slate-100">{{ Product::rupiah($p->selling_price) }} <span class="text-slate-500 dark:text-slate-400">/ {{ $p->unit_label }}</span></dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="text-slate-500 dark:text-slate-400">Stok{{ $filters['area'] !== '' ? ' area' : '' }}</dt>
                                <dd class="text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num((int) $p->stock_qty) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="text-slate-500 dark:text-slate-400">Terjual 30 hari</dt>
                                <dd class="text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $soldOf($p) }}</dd>
                            </div>
                            @if ($statusText !== 'Aktif')
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Status</dt>
                                    <dd class="text-right font-bold {{ $statusClass }}">
                                        @if ($reviewUrl($p))
                                            <a href="{{ $reviewUrl($p) }}" class="{{ $reviewLink }}" title="Tinjau di Approval">{{ $statusText }}</a>
                                        @else
                                            {{ $statusText }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        </dl>
                        <div class="mt-2 flex justify-end">
                            <a href="{{ route('master.products.show', $p) }}" class="{{ $actionLink }}" aria-label="Detail {{ $p->name }}">Detail</a>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($products->hasPages())
                <div class="-mx-4 mt-6 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:px-6 dark:border-slate-800">
                    {{ $products->onEachSide(1)->links('pagination.master') }}
                </div>
            @endif
        @endif
    </section>
</x-master-layout>
