@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';

    // <dl> berbentuk grid: 1 kolom di mobile, 2 kolom mulai sm.
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $ddBase = 'mt-1 min-w-0 break-words text-sm';
    $dd = $ddBase.' font-medium text-slate-900 dark:text-slate-100';
    $muted = 'font-normal text-slate-500 dark:text-slate-400';

    // Teks berwarna (tanpa badge), sama dengan halaman daftar.
    $activeText = fn (bool $active) => $active ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400';
    $statusClass = $outlet->order_status->textClass();

    $formatDateTime = fn ($date) => $date?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');

    // Aksi di kartu "Tindakan": tombol teks, target sentuh 44px di layar kecil.
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-semibold hover:underline focus:outline-none focus-visible:ring-2 lg:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    // Kunjungan: $visits (10 terakhir), $lastVisit (terakhir, bukan dibatalkan), $suggestedVisit
    // (= $lastVisit bila outlet belum punya titik). Dikirim controller.
    $visits ??= collect();
    $lastVisit ??= null;
    $suggestedVisit ??= null;
    $visitDate = fn ($date) => $date?->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY');
    $suggestedPoint = $suggestedVisit
        ? rtrim(rtrim(number_format($suggestedVisit->check_in_latitude, 7, '.', ''), '0'), '.').', '.rtrim(rtrim(number_format($suggestedVisit->check_in_longitude, 7, '.', ''), '0'), '.')
        : null;

    $payload = [
        'name' => $outlet->name,
        'code' => $outlet->code,
        'statusUrl' => route('master.outlets.status', $outlet),
        'deleteUrl' => route('master.outlets.destroy', $outlet),
        'active' => (bool) $outlet->is_active,
        'pointUrl' => $suggestedVisit ? route('master.outlets.visit-location', $outlet) : null,
        'point' => $suggestedPoint,
    ];

    $areaName = $outlet->area?->name;
    $areaInactive = $outlet->area && ! $outlet->area->is_active;
    // Koordinat tanpa nol berlebih, mis. "-7.4722000" -> "-7.4722".
    $coord = fn ($value) => $value === null ? null : rtrim(rtrim((string) $value, '0'), '.');
    $latText = $coord($outlet->latitude);
    $lngText = $coord($outlet->longitude);
    $coordPair = $outlet->has_location ? $latText.', '.$lngText : null;
    $mapsUrl = $outlet->has_location
        ? 'https://www.google.com/maps?q='.rawurlencode($latText.','.$lngText)
        : null;
    $directionsUrl = $outlet->has_location
        ? 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($latText.','.$lngText)
        : null;
@endphp

<x-master-layout title="Detail Outlet" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => 'Detail'],
]" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'status',
            target: @js($payload),
            trigger: null,
            submitting: false,
            ask(mode, el) {
                this.mode = mode;
                this.trigger = el;
                this.submitting = false;
                this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.dialog);
            },
            close() {
                if (! this.dialog || this.submitting) return;
                this.dialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            trap(e) {
                if (! this.$refs.dialog) return;
                const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex=\'-1\'])')]
                    .filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }"
         x-on:keydown.escape.window="close()">

        <x-page-header label="WILAYAH" title="Detail Outlet" subtitle="Data toko, lokasi, dan riwayat order.">
            <x-slot:actions>
                <x-page-header-button :href="route('master.outlets.edit', $outlet)">Ubah</x-page-header-button>
                <x-page-header-button variant="outline" :href="route('master.outlets.index')">Kembali ke daftar</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- Alert + kartu ringkasan (naik menimpa header band) + kartu detail. --}}
        <x-page-overlap class="space-y-6">
            @include('master.users._flash')

            @if ($pendingChange ?? null)
                <div role="status" class="flex flex-col gap-1 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:gap-4 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300" data-testid="pending-outlet-change">
                    <p class="min-w-0">Ada pengajuan perubahan data outlet yang menunggu approval.</p>
                    <a href="{{ route('master.approvals.show', ['outlet_change', $pendingChange->id]) }}"
                       class="inline-flex min-h-[44px] shrink-0 items-center self-start rounded font-semibold underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 sm:min-h-0 sm:self-auto">Tinjau</a>
                </div>
            @endif

            {{-- 1. Kartu ringkasan --}}
            <section aria-label="Ringkasan outlet" class="{{ $card }} flex flex-col xl:flex-row">
                <div class="flex min-w-0 items-center gap-4 p-5 xl:w-[38%] xl:shrink-0">
                    {{-- Foto toko; bila tidak ada / gagal dimuat -> kotak huruf awal nama. --}}
                    @php $initialBox = 'inline-flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-xl font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400'; @endphp
                    @if ($outlet->photo_url)
                        <img src="{{ $outlet->photo_url }}" alt="Foto tampak depan {{ $outlet->name }}"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='';"
                             class="h-16 w-16 shrink-0 rounded-lg border border-slate-200 object-cover dark:border-slate-700">
                        <span class="{{ $initialBox }}" style="display: none" aria-hidden="true">{{ $outlet->initial() }}</span>
                    @else
                        <span class="{{ $initialBox }}" aria-hidden="true">{{ $outlet->initial() }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="break-words text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</p>
                        <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">{{ $outlet->code }} · {{ $areaName ?? '-' }}</p>
                        <p class="mt-1 text-sm font-bold">
                            <span class="{{ $statusClass }}">{{ $outlet->order_status_label }}</span>
                            <span class="font-normal text-slate-400 dark:text-slate-500" aria-hidden="true">·</span>
                            <span class="{{ $activeText((bool) $outlet->is_active) }}">{{ $outlet->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" data-testid="last-visit">
                            @if ($lastVisit)
                                Kunjungan terakhir: {{ $visitDate($lastVisit->check_in_at) }} oleh {{ $lastVisit->user?->name ?? '-' }}
                            @else
                                Belum pernah dikunjungi
                            @endif
                        </p>
                    </div>
                </div>

                <dl class="grid flex-1 grid-cols-2 content-center gap-x-6 gap-y-4 border-t border-slate-200 p-5 sm:grid-cols-4 xl:border-l xl:border-t-0 dark:border-slate-800">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Tipe</dt>
                        <dd class="{{ $dd }}">{{ $outlet->type_label }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Pemilik</dt>
                        <dd class="{{ $dd }}">{{ $outlet->owner_name ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">No HP</dt>
                        <dd class="{{ $dd }} whitespace-nowrap">{{ $outlet->phone ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Titik lokasi</dt>
                        <dd class="{{ $ddBase }} font-bold {{ $activeText($outlet->has_location) }}">{{ $outlet->has_location ? 'Sudah ditandai' : 'Belum' }}</dd>
                    </div>
                </dl>
            </section>

            {{-- 2. Kartu detail: 1 kolom, 2 kolom mulai lg. --}}
            <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-2">
                {{-- Data outlet --}}
                <section aria-labelledby="card-outlet-heading" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-outlet-heading" class="{{ $cardTitle }}">Data outlet</h2>
                    </div>
                    <dl class="{{ $dl }}">
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Kode outlet</dt>
                            <dd class="{{ $dd }}">{{ $outlet->code }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Nama outlet</dt>
                            <dd class="{{ $dd }}">{{ $outlet->name }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Tipe</dt>
                            <dd class="{{ $dd }}">{{ $outlet->type_label }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Area</dt>
                            <dd class="{{ $dd }}">
                                {{ $areaName ?? '-' }}
                                @if ($areaInactive)
                                    <span class="{{ $muted }}">(area nonaktif)</span>
                                @endif
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Pemilik</dt>
                            <dd class="{{ $dd }}">{{ $outlet->owner_name ?: '-' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">No HP (WhatsApp)</dt>
                            <dd class="{{ $dd }}">{{ $outlet->phone ?: '-' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Status aktif</dt>
                            <dd class="{{ $ddBase }} font-bold {{ $activeText((bool) $outlet->is_active) }}">{{ $outlet->is_active ? 'Aktif' : 'Nonaktif' }}</dd>
                        </div>
                    </dl>
                </section>

                {{-- Riwayat order --}}
                <section aria-labelledby="card-order-heading" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-order-heading" class="{{ $cardTitle }}">Riwayat order</h2>
                    </div>
                    <dl class="{{ $dl }}">
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Status order</dt>
                            <dd class="{{ $ddBase }} font-bold {{ $statusClass }}">
                                {{ $outlet->order_status_label }}
                                @if ($outlet->is_effective_call)
                                    <span class="{{ $muted }}">· dihitung EC</span>
                                @endif
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Jumlah order</dt>
                            <dd class="{{ $dd }} tabular-nums">{{ $outlet->order_count > 0 ? number_format($outlet->order_count, 0, ',', '.') : '-' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Order pertama</dt>
                            <dd class="{{ $dd }}">{{ $formatDateTime($outlet->first_order_at) ?? '-' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Order terakhir</dt>
                            <dd class="{{ $dd }}">{{ $formatDateTime($outlet->last_order_at) ?? '-' }}</dd>
                        </div>
                        <div class="min-w-0 sm:col-span-2">
                            <dt class="{{ $dt }}">Omzet 30 hari terakhir</dt>
                            <dd class="{{ $dd }} tabular-nums">{{ \App\Models\Order::rupiah($omzet30) }} <span class="{{ $muted }}">· order terverifikasi</span></dd>
                        </div>
                    </dl>

                    <div class="border-t border-slate-200 dark:border-slate-800">
                        <p class="px-5 pt-4 text-xs font-medium text-slate-500 dark:text-slate-400">{{ $orders->isEmpty() ? 'Belum ada order.' : $orders->count().' order terakhir' }}</p>
                        @if ($orders->isNotEmpty())
                            <ul class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($orders as $o)
                                    <li>
                                        <a href="{{ route('master.orders.show', $o) }}"
                                           class="flex items-start justify-between gap-3 px-5 py-2.5 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:ring-blue-500"
                                           aria-label="Detail order {{ $o->number }}">
                                            <span class="min-w-0">
                                                <span class="block text-sm font-semibold tabular-nums text-blue-700 dark:text-blue-400">{{ $o->number }}</span>
                                                <span class="block break-words text-xs text-slate-500 dark:text-slate-400">
                                                    {{ $o->order_date->locale('id')->isoFormat('D MMM YYYY') }} · {{ $o->creator?->name ?? '-' }} · {{ $o->items_count }} item
                                                </span>
                                            </span>
                                            <span class="shrink-0 text-right">
                                                <span class="block text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ \App\Models\Order::rupiah($o->total) }}</span>
                                                <span class="block text-xs font-bold {{ $o->status->textClass() }}">{{ $o->status_label }}</span>
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <div class="pb-4"></div>
                        @endif
                    </div>
                </section>

                {{-- Konsinyasi (lebar penuh): ringkasan tervalidasi, sisa titipan per produk, aktivitas terakhir. --}}
                @php
                    $cs = $consignmentSummary ?? null;
                    $consignmentStocks ??= collect();
                    $consignmentActivity ??= collect();
                    $hasConsignment = $cs && ($cs['billed'] > 0 || $cs['paid'] > 0 || $consignmentStocks->isNotEmpty() || $consignmentActivity->isNotEmpty());
                    $rpC = fn (int $v) => \App\Models\ConsignmentDocument::rupiah($v);
                    $thC = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
                @endphp
                <section aria-labelledby="card-consignment-heading" class="{{ $card }} lg:col-span-2">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-consignment-heading" class="{{ $cardTitle }}">Konsinyasi</h2>
                    </div>

                    @if (! $hasConsignment)
                        <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada konsinyasi.</p>
                    @else
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-4 px-5 py-4 lg:grid-cols-4">
                            <div class="min-w-0">
                                <dt class="{{ $dt }}">Sisa titipan</dt>
                                <dd class="{{ $dd }} tabular-nums">{{ number_format($cs['units'], 0, ',', '.') }} unit <span class="{{ $muted }}">· {{ $rpC($cs['value']) }}</span></dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="{{ $dt }}">Total tagihan</dt>
                                <dd class="{{ $dd }} tabular-nums">{{ $rpC($cs['billed']) }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="{{ $dt }}">Sudah dibayar</dt>
                                <dd class="{{ $ddBase }} font-medium tabular-nums text-emerald-700 dark:text-emerald-400">{{ $rpC($cs['paid']) }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="{{ $dt }}">Sisa piutang</dt>
                                <dd class="{{ $ddBase }} font-bold tabular-nums {{ $cs['receivable'] > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-slate-100' }}" data-testid="outlet-consignment-receivable">{{ $rpC($cs['receivable']) }}</dd>
                            </div>
                        </dl>

                        <div class="grid grid-cols-1 border-t border-slate-200 lg:grid-cols-2 lg:divide-x lg:divide-slate-200 dark:border-slate-800 dark:lg:divide-slate-800">
                            {{-- Stok konsinyasi per produk --}}
                            <div class="min-w-0">
                                <p class="px-5 pt-4 text-xs font-medium text-slate-500 dark:text-slate-400">{{ $consignmentStocks->isEmpty() ? 'Tidak ada sisa titipan.' : 'Stok konsinyasi per produk' }}</p>
                                @if ($consignmentStocks->isNotEmpty())
                                    <div class="mt-2 overflow-x-auto">
                                        <table class="w-full min-w-[420px] text-sm">
                                            <thead>
                                                <tr class="border-b border-slate-200 dark:border-slate-800">
                                                    <th scope="col" class="{{ $thC }} pl-5">Produk</th>
                                                    <th scope="col" class="{{ $thC }} text-right">Sisa</th>
                                                    <th scope="col" class="{{ $thC }} text-right">Harga titip</th>
                                                    <th scope="col" class="{{ $thC }} pr-5 text-right">Nilai</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                @foreach ($consignmentStocks as $s)
                                                    <tr>
                                                        <td class="py-2.5 pl-5 pr-3">
                                                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $s->product?->sku }}</span>
                                                            <span class="block break-words font-medium text-slate-900 dark:text-slate-100">{{ $s->product?->name ?? '-' }}</span>
                                                        </td>
                                                        <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ number_format($s->quantity, 0, ',', '.') }}</td>
                                                        <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $rpC($s->unit_price) }}</td>
                                                        <td class="whitespace-nowrap py-2.5 pl-3 pr-5 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $rpC($s->value) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <div class="pb-4"></div>
                                @endif
                            </div>

                            {{-- 10 dokumen/pembayaran terakhir --}}
                            <div class="min-w-0 border-t border-slate-200 lg:border-t-0 dark:border-slate-800">
                                <p class="px-5 pt-4 text-xs font-medium text-slate-500 dark:text-slate-400">{{ $consignmentActivity->count() }} dokumen &amp; pembayaran terakhir</p>
                                <ul class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($consignmentActivity as $a)
                                        <li>
                                            <a href="{{ $a['url'] }}"
                                               class="flex items-start justify-between gap-3 px-5 py-2.5 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:ring-blue-500"
                                               aria-label="Detail {{ $a['number'] }}">
                                                <span class="min-w-0">
                                                    <span class="block text-sm font-semibold tabular-nums text-blue-700 dark:text-blue-400">{{ $a['number'] }}</span>
                                                    <span class="block break-words text-xs text-slate-500 dark:text-slate-400">
                                                        {{ $a['date']->locale('id')->isoFormat('D MMM YYYY') }} · <span class="font-semibold {{ $a['typeClass'] }}">{{ $a['type'] }}</span>
                                                    </span>
                                                </span>
                                                <span class="shrink-0 text-right">
                                                    <span class="block text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $rpC($a['value']) }}</span>
                                                    <span class="block text-xs font-bold {{ $a['status']->textClass() }}">{{ $a['status']->label() }}</span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif
                </section>

                {{-- Alamat & lokasi (lebar penuh): peta di atas (mobile) / kanan ±60% (lg). --}}
                <section aria-labelledby="card-lokasi-heading" class="{{ $card }} lg:col-span-2">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-lokasi-heading" class="{{ $cardTitle }}">Alamat &amp; lokasi</h2>
                    </div>
                    <div class="grid grid-cols-1 gap-5 p-5 lg:grid-cols-5 lg:gap-6">
                        {{-- Peta (atau placeholder setinggi peta) --}}
                        <div class="min-w-0 lg:order-2 lg:col-span-3">
                            @if ($outlet->has_location)
                                <x-google-map-embed :lat="$outlet->latitude" :lng="$outlet->longitude" :label="$outlet->name" />
                            @else
                                <div class="flex h-60 flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 text-center lg:h-80 dark:border-slate-700 dark:bg-slate-900">
                                    <p class="text-sm text-slate-600 dark:text-slate-400">Titik lokasi belum ditandai.</p>
                                    <a href="{{ route('master.outlets.edit', $outlet) }}" class="{{ $actionLink }}">Tandai lokasi</a>
                                </div>
                            @endif
                        </div>

                        {{-- Data & aksi --}}
                        <div class="min-w-0 lg:order-1 lg:col-span-2">
                            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                                <div class="min-w-0 sm:col-span-2">
                                    <dt class="{{ $dt }}">Alamat</dt>
                                    <dd class="{{ $dd }} whitespace-pre-line">{{ $outlet->address }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="{{ $dt }}">Latitude</dt>
                                    <dd class="{{ $dd }} tabular-nums">{{ $latText ?? '-' }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="{{ $dt }}">Longitude</dt>
                                    <dd class="{{ $dd }} tabular-nums">{{ $lngText ?? '-' }}</dd>
                                </div>
                            </dl>

                            {{-- Outlet belum punya titik & pernah dikunjungi: usulkan titik check-in terakhir. --}}
                            @if ($suggestedVisit)
                                <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200" data-testid="suggested-point">
                                    <p class="font-semibold">Titik usulan dari kunjungan terakhir</p>
                                    <p class="mt-1 tabular-nums">{{ $suggestedPoint }}</p>
                                    <p class="text-xs text-blue-800 dark:text-blue-300">
                                        Check-in {{ $visitDate($suggestedVisit->check_in_at) }} oleh {{ $suggestedVisit->user?->name ?? '-' }} · akurasi ±{{ (int) round($suggestedVisit->check_in_accuracy) }} m
                                    </p>
                                    <div class="mt-2 flex flex-wrap items-center gap-x-6">
                                        <a href="https://www.google.com/maps?q={{ rawurlencode(str_replace(' ', '', $suggestedPoint)) }}" target="_blank" rel="noopener" class="{{ $actionLink }}">Google Maps</a>
                                        <button type="button" x-on:click="ask('point', $el)" class="{{ $actionLink }}">Pakai titik ini</button>
                                    </div>
                                </div>
                            @endif

                            @if ($outlet->has_location)
                                <div class="mt-4 flex flex-wrap items-center gap-x-6"
                                     x-data="{
                                         copied: false,
                                         timer: null,
                                         async copy(text) {
                                             try {
                                                 await navigator.clipboard.writeText(text);
                                             } catch (e) {
                                                 {{-- Cadangan bila Clipboard API tidak tersedia (mis. bukan HTTPS). --}}
                                                 const ta = document.createElement('textarea');
                                                 ta.value = text;
                                                 ta.setAttribute('readonly', '');
                                                 ta.style.position = 'fixed';
                                                 ta.style.opacity = '0';
                                                 document.body.appendChild(ta);
                                                 ta.select();
                                                 document.execCommand('copy');
                                                 ta.remove();
                                             }
                                             this.copied = true;
                                             clearTimeout(this.timer);
                                             this.timer = setTimeout(() => this.copied = false, 2000);
                                         },
                                     }">
                                    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="{{ $actionLink }}">Buka di Google Maps</a>
                                    <a href="{{ $directionsUrl }}" target="_blank" rel="noopener" class="{{ $actionLink }}">Petunjuk arah</a>
                                    <button type="button" class="{{ $actionLink }}"
                                            x-on:click="copy(@js($coordPair))"
                                            x-text="copied ? 'Tersalin' : 'Salin koordinat'">Salin koordinat</button>
                                    <span class="sr-only" aria-live="polite" x-text="copied ? 'Koordinat tersalin' : ''"></span>
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

                {{-- Riwayat kunjungan (lebar penuh, setelah alamat): 10 kunjungan terakhir. --}}
                <section aria-labelledby="card-visits-heading" class="{{ $card }} lg:col-span-2">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-visits-heading" class="{{ $cardTitle }}">Riwayat kunjungan</h2>
                        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ \App\Http\Controllers\Master\OutletController::VISIT_HISTORY }} kunjungan terakhir.</p>
                    </div>
                    @if ($visits->isEmpty())
                        <p class="px-5 py-8 text-center text-sm text-slate-600 dark:text-slate-400">Belum pernah dikunjungi.</p>
                    @else
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($visits as $v)
                                @php $distance = \App\Models\Visit::formatDistance($v->check_in_distance); @endphp
                                <li class="flex flex-col gap-1 px-5 py-3 sm:flex-row sm:items-center sm:gap-4">
                                    <div class="w-36 shrink-0 text-sm tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ $visitDate($v->check_in_at) }}, {{ \App\Models\Visit::clock($v->check_in_at) }}
                                    </div>
                                    <div class="min-w-0 flex-1 text-sm">
                                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $v->user?->name ?? '-' }}</span>
                                        <span class="{{ $muted }}">{{ $v->user?->roleLabel() }}</span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-3 text-sm sm:justify-end">
                                        @if ($v->result)
                                            <span class="font-bold {{ $v->result->textClass() }}">{{ $v->result_label }}</span>
                                        @else
                                            <span class="font-bold {{ $v->status->textClass() }}">{{ $v->status_label }}</span>
                                        @endif
                                        @if ($v->status !== \App\Enums\VisitStatus::Dibatalkan)
                                            <span class="tabular-nums text-slate-500 dark:text-slate-400">{{ $v->duration_label }}</span>
                                        @endif
                                        @if ($distance)
                                            <span class="tabular-nums text-slate-500 dark:text-slate-400">{{ $distance }}</span>
                                        @endif
                                        @if ($v->outside_radius)
                                            <span class="text-xs font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>
                                        @elseif ($v->no_outlet_location)
                                            <span class="text-xs font-medium text-amber-700 dark:text-amber-400">Tanpa titik lokasi</span>
                                        @endif
                                        <a href="{{ route('master.visits.show', $v) }}" class="{{ $actionLink }}" aria-label="Lihat kunjungan {{ $visitDate($v->check_in_at) }} oleh {{ $v->user?->name }}">Lihat</a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                {{-- Catatan & riwayat data --}}
                <section aria-labelledby="card-catatan-heading" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-catatan-heading" class="{{ $cardTitle }}">Catatan &amp; riwayat data</h2>
                    </div>
                    <dl class="{{ $dl }}">
                        <div class="min-w-0 sm:col-span-2">
                            <dt class="{{ $dt }}">Catatan</dt>
                            <dd class="{{ $dd }} whitespace-pre-line">{{ $outlet->notes ?: '-' }}</dd>
                        </div>
                        <div class="min-w-0 sm:col-span-2">
                            <dt class="{{ $dt }}">Dibuat oleh</dt>
                            <dd class="{{ $dd }}">
                                @if ($outlet->creator)
                                    {{ $outlet->creator->name }}
                                    <span class="{{ $muted }}">{{ '@'.$outlet->creator->username }}{{ $outlet->creator->trashed() ? ' · dihapus' : '' }}</span>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Tanggal dibuat</dt>
                            <dd class="{{ $dd }}">{{ $formatDateTime($outlet->created_at) ?? '-' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Terakhir diubah</dt>
                            <dd class="{{ $dd }}">{{ $formatDateTime($outlet->updated_at) ?? '-' }}</dd>
                        </div>
                    </dl>
                </section>

                {{-- Tindakan, lebar penuh, paling bawah --}}
                <section aria-labelledby="card-actions-heading" class="{{ $card }} lg:col-span-2">
                    <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <h2 id="card-actions-heading" class="{{ $cardTitle }}">Tindakan</h2>
                            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Outlet nonaktif tidak muncul di pilihan kunjungan dan order.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-6">
                            <a href="{{ route('master.outlets.edit', $outlet) }}" class="{{ $actionLink }}">Ubah</a>
                            <button type="button" x-on:click="ask('status', $el)" class="{{ $actionLink }}">
                                {{ $outlet->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                            <button type="button" x-on:click="ask('delete', $el)" class="{{ $actionDanger }}">Hapus</button>
                        </div>
                    </div>
                </section>
            </div>
        </x-page-overlap>

        @include('master.outlets._confirm-dialog')
    </div>
</x-master-layout>
