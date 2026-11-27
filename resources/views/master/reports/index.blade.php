{{--
    Export Laporan (master). Daftar & keterangan kolom di config/reports.php.
    - Lap. Order: Per order / Per item; filter periode, area, status (default Terverifikasi), dibuat oleh,
      outlet -> GET master.reports.orders.
    - Lap. Piutang: Ringkasan per outlet / Detail transaksi; sumber konsinyasi (modul Kasir belum ada);
      filter periode (detail), area, outlet, tampilkan semua (ringkasan) -> GET master.reports.receivables.
    - Lap. Konsinyasi: item dokumen tervalidasi; filter periode, area, jenis, outlet -> GET master.reports.consignments.
    Variabel: $filters (order), $consignmentFilters, $periods, $kinds, $areas, $creators, $outlets, $consignmentOutlets.
--}}
@php
    use App\Enums\ConsignmentDocumentType;
    use App\Enums\OrderStatus;

    $reports = config('reports');
    $cf = $consignmentFilters;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $isCustom = $filters['period'] === 'custom';
    $kindColumns = $reports['orders']['kinds'];
    $radioCard = 'flex min-h-[56px] cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 focus-within:ring-2 focus-within:ring-blue-700 dark:focus-within:ring-blue-500';
    $radioOn = 'border-blue-700 bg-blue-50 dark:border-blue-500 dark:bg-blue-500/10';
    $radioOff = 'border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50';
    $radio = 'mt-0.5 h-5 w-5 shrink-0 border-slate-300 text-blue-800 focus:ring-0 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500';
    $available = fn (array $r) => $r['available']
        ? '<p class="text-sm font-medium text-emerald-700 dark:text-emerald-400">Tersedia</p>'
        : '<p class="text-sm font-medium text-slate-500 dark:text-slate-400">Belum tersedia</p>';
@endphp

<x-master-layout title="Export Laporan" :flash="false">
    <x-page-header label="LAPORAN" title="Export Laporan" subtitle="Unduh laporan dalam format Excel (.xlsx)." />

    <x-page-overlap class="space-y-6">
        {{-- Lap. Order --}}
        <section aria-labelledby="report-order-title" class="{{ $card }}">
            <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="report-order-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['orders']['title'] }}</h2>
                {!! $available($reports['orders']) !!}
            </div>

            <form method="GET" action="{{ route('master.reports.orders') }}" class="space-y-5 p-5"
                  x-data="{ period: @js($filters['period']), kind: @js($filters['kind']) }">
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis laporan</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($kinds as $value => $label)
                            <label class="flex min-h-[56px] cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 focus-within:ring-2 focus-within:ring-blue-700 dark:focus-within:ring-blue-500"
                                   x-bind:class="kind === @js($value) ? 'border-blue-700 bg-blue-50 dark:border-blue-500 dark:bg-blue-500/10' : 'border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50'">
                                <input type="radio" name="jenis" value="{{ $value }}" x-model="kind" @checked($filters['kind'] === $value)
                                       class="mt-0.5 h-5 w-5 shrink-0 border-slate-300 text-blue-800 focus:ring-0 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $label }}</span>
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $kindColumns[$value] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <div class="min-w-0">
                        <x-input-label for="report-periode" value="Periode" />
                        <x-select-input id="report-periode" name="periode" class="mt-1.5 block h-11 w-full" x-model="period">
                            @foreach ($periods as $value => $label)
                                <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div x-show="period === 'custom'" @unless ($isCustom) x-cloak @endunless class="grid min-w-0 grid-cols-2 gap-3 md:col-span-1 lg:col-span-2">
                        <div class="min-w-0">
                            <x-input-label for="report-dari" value="Dari" />
                            <x-text-input id="report-dari" name="dari" type="date" class="mt-1.5 block h-11 w-full" :value="$filters['dari']"
                                          x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" />
                        </div>
                        <div class="min-w-0">
                            <x-input-label for="report-sampai" value="Sampai" />
                            <x-text-input id="report-sampai" name="sampai" type="date" class="mt-1.5 block h-11 w-full" :value="$filters['sampai']"
                                          x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" />
                        </div>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="report-area" value="Area" />
                        <x-select-input id="report-area" name="area" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua area</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected($filters['area'] === $area->id)>{{ $area->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="report-status" value="Status order" />
                        <x-select-input id="report-status" name="status" class="mt-1.5 block h-11 w-full">
                            @foreach (OrderStatus::cases() as $st)
                                <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                            @endforeach
                            <option value="semua" @selected($filters['status'] === 'semua')>Semua status</option>
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="report-user" value="Dibuat oleh" />
                        <x-select-input id="report-user" name="dibuat_oleh" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($creators as $u)
                                <option value="{{ $u->id }}" @selected($filters['user'] === $u->id)>{{ $u->name }} ({{ $u->roleLabel() }}){{ $u->trashed() ? ' (dihapus)' : '' }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="report-outlet" value="Outlet" />
                        <x-select-input id="report-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua outlet</option>
                            @foreach ($outlets as $o)
                                <option value="{{ $o->id }}" @selected($filters['outlet'] === $o->id)>{{ $o->name }} · {{ $o->code }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                </div>

                <div class="flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Omzet dihitung dari order terverifikasi. Nilai uang dalam Rupiah.</p>
                    <button type="submit" class="{{ $btnPrimary }}">
                        <x-icon name="arrow-down-tray" />
                        Unduh Excel
                    </button>
                </div>
            </form>
        </section>

        {{-- Lap. Piutang (sumber konsinyasi) --}}
        <section aria-labelledby="report-ar-title" class="{{ $card }}">
            <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="report-ar-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['receivables']['title'] }}</h2>
                {!! $available($reports['receivables']) !!}
            </div>

            <form method="GET" action="{{ route('master.reports.receivables') }}" class="space-y-5 p-5"
                  x-data="{ period: @js($cf['period']), kind: @js($cf['kind']) }">
                <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">{{ $reports['receivables']['note'] }}</p>

                <fieldset>
                    <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis laporan</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($reports['receivables']['kinds'] as $value => $kind)
                            <label class="{{ $radioCard }}" x-bind:class="kind === @js($value) ? @js($radioOn) : @js($radioOff)">
                                <input type="radio" name="jenis" value="{{ $value }}" x-model="kind" @checked($cf['kind'] === $value) class="{{ $radio }}">
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $kind['label'] }}</span>
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $kind['columns'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <template x-if="kind === 'detail'">
                        <div class="contents">
                            @include('master.reports._period-fields', ['prefix' => 'ar', 'filters' => $cf, 'periods' => $periods])
                        </div>
                    </template>
                    <div class="min-w-0">
                        <x-input-label for="ar-area" value="Area" />
                        <x-select-input id="ar-area" name="area" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua area</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected($cf['area'] === $area->id)>{{ $area->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="ar-outlet" value="Outlet" />
                        <x-select-input id="ar-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua outlet</option>
                            @foreach ($consignmentOutlets as $o)
                                <option value="{{ $o->id }}" @selected($cf['outlet'] === $o->id)>{{ $o->name }} · {{ $o->code }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <label x-show="kind === 'ringkasan'" class="flex min-h-[44px] cursor-pointer items-center gap-2 self-end text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="semua" value="1" @checked($cf['all']) x-bind:disabled="kind !== 'ringkasan'"
                               class="h-5 w-5 rounded border-slate-300 text-blue-800 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
                        Tampilkan semua outlet (termasuk yang sudah lunas)
                    </label>
                </div>

                <div class="flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Hanya lapor terjual &amp; pembayaran tervalidasi. Nilai uang dalam Rupiah. Keterangan lengkap di sheet Info.</p>
                    <button type="submit" class="{{ $btnPrimary }}">
                        <x-icon name="arrow-down-tray" />
                        Unduh Excel
                    </button>
                </div>
            </form>
        </section>

        {{-- Lap. Konsinyasi --}}
        <section aria-labelledby="report-consignment-title" class="{{ $card }}">
            <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="report-consignment-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['consignments']['title'] }}</h2>
                {!! $available($reports['consignments']) !!}
            </div>

            <form method="GET" action="{{ route('master.reports.consignments') }}" class="space-y-5 p-5"
                  x-data="{ period: @js($cf['period']) }">
                <p class="text-xs text-slate-500 dark:text-slate-400">Kolom: {{ $reports['consignments']['columns'] }}</p>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @include('master.reports._period-fields', ['prefix' => 'cs', 'filters' => $cf, 'periods' => $periods])
                    <div class="min-w-0">
                        <x-input-label for="cs-area" value="Area" />
                        <x-select-input id="cs-area" name="area" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua area</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected($cf['area'] === $area->id)>{{ $area->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="cs-type" value="Jenis" />
                        <x-select-input id="cs-type" name="jenis_dokumen" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua jenis</option>
                            @foreach (ConsignmentDocumentType::cases() as $type)
                                <option value="{{ $type->value }}" @selected($cf['type'] === $type->value)>{{ $type->label() }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="cs-outlet" value="Outlet" />
                        <x-select-input id="cs-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua outlet</option>
                            @foreach ($consignmentOutlets as $o)
                                <option value="{{ $o->id }}" @selected($cf['outlet'] === $o->id)>{{ $o->name }} · {{ $o->code }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                </div>

                <div class="flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Hanya dokumen tervalidasi. Nilai uang dalam Rupiah.</p>
                    <button type="submit" class="{{ $btnPrimary }}">
                        <x-icon name="arrow-down-tray" />
                        Unduh Excel
                    </button>
                </div>
            </form>
        </section>
    </x-page-overlap>
</x-master-layout>
