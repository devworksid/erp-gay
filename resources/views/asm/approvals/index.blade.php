{{--
    Approval ASM: kotak masuk semua dokumen yang menunggu persetujuan ASM.
    Proses setuju/tolak TIDAK di halaman ini; tiap baris "Periksa" membuka halaman
    detail yang sudah ada (Rekap Order, Report Konsinyasi), aksi tetap di sana.

    Variabel:
      $filters      : array{type, sales, dari, sampai, q, page}
      $counts       : array{order: int, lapor: int}
      $items        : LengthAwarePaginator<array<string, mixed>>
      $salesOptions : Collection<User>
      $hasAreas     : bool
      $typeLabels   : array<string, string>
--}}
@php
    use App\Services\AsmApprovalInboxService;
    use Carbon\CarbonImmutable;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $muted = 'text-slate-500 dark:text-slate-400';

    $tz = 'Asia/Jakarta';
    $now = CarbonImmutable::now($tz);
    $local = fn ($dt) => $dt instanceof \DateTimeInterface
        ? CarbonImmutable::instance($dt)->setTimezone($tz)->locale('id')
        : ($dt instanceof \Carbon\CarbonInterface ? $dt->copy()->setTimezone($tz)->locale('id') : null);

    $dateLabel = fn ($dt) => $local($dt)?->isoFormat('D MMM YYYY') ?? '-';
    $agoLabel  = fn ($dt) => $local($dt)?->diffForHumans($now) ?? '';

    // Baris lebih dari 1 hari menunggu → tanggal merah
    $isLate = fn (array $item) => $now->diffInHours($item['submitted_at'], false) <= -24;

    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $rp  = fn (int $v) => 'Rp '.number_format($v, 0, ',', '.');

    // Kartu ringkasan: Total + maks 2 jenis utama + Lainnya (bila perlu)
    $totalPending = array_sum($counts);

    // 2 jenis utama (urut nilai terbesar)
    arsort($counts);
    $mainTypes = array_slice($counts, 0, 2, true);
    $otherCount = $totalPending - array_sum($mainTypes);

    $summaryCards = [
        ['label' => 'Total Menunggu', 'value' => $totalPending, 'class' => 'text-amber-700 dark:text-amber-400', 'main' => true],
    ];
    foreach ($mainTypes as $typeKey => $typeCount) {
        $summaryCards[] = [
            'label' => $typeLabels[$typeKey] ?? $typeKey,
            'value' => $typeCount,
            'class' => 'text-slate-900 dark:text-slate-100',
            'main' => false,
        ];
    }
    if ($otherCount > 0) {
        $summaryCards[] = ['label' => 'Lainnya', 'value' => $otherCount, 'class' => 'text-slate-900 dark:text-slate-100', 'main' => false];
    }

    $hasFilters = $filters['type'] !== '' || $filters['sales'] > 0 || $filters['dari'] !== null || $filters['sampai'] !== null || $filters['q'] !== '';
@endphp

<x-asm-layout title="Approval" :flash="false">
    <x-page-header label="PERSETUJUAN" title="Approval" subtitle="Kotak masuk semua dokumen yang menunggu persetujuan Anda." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        @unless ($hasAreas)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Anda belum ditugaskan ke area mana pun. Hubungi Master.
            </p>
        @endunless

        {{-- Kartu ringkasan --}}
        <section class="grid gap-4 {{ count($summaryCards) >= 3 ? 'sm:grid-cols-2 lg:grid-cols-4' : 'sm:grid-cols-' . count($summaryCards) }}">
            @foreach ($summaryCards as $sc)
                <div class="{{ $card }} p-4">
                    <p class="text-xs {{ $muted }}">{{ $sc['label'] }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums {{ $sc['class'] }}">{{ $num($sc['value']) }}</p>
                </div>
            @endforeach
        </section>

        {{-- Filter --}}
        <section class="{{ $card }} p-4 sm:p-5">
            <x-filter-bar :action="route('asm.approval.index')" label="Filter pengajuan"
                          grid="sm:grid-cols-2 lg:grid-cols-5"
                          :active="$hasFilters"
                          :summary="'Menampilkan ' . $num($items->total()) . ' pengajuan menunggu'">
                <div class="min-w-0">
                    <x-input-label for="f-jenis" value="Jenis" />
                    <x-select-input id="f-jenis" name="jenis" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($typeLabels as $key => $label)
                            <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="f-sales" value="Sales / Pengaju" />
                    <x-select-input id="f-sales" name="sales" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($salesOptions as $s)
                            <option value="{{ $s->id }}" @selected($filters['sales'] == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="f-dari" value="Dari" />
                    <input type="date" id="f-dari" name="dari"
                           value="{{ $filters['dari'] ?? '' }}"
                           class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div class="min-w-0">
                    <x-input-label for="f-sampai" value="Sampai" />
                    <input type="date" id="f-sampai" name="sampai"
                           value="{{ $filters['sampai'] ?? '' }}"
                           class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <x-filter-search name="q" :value="$filters['q']" label="Cari" placeholder="Nomor / outlet" />
            </x-filter-bar>
        </section>

        {{-- Daftar --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Daftar Pengajuan</h2>
            </div>

            @if ($items->isEmpty())
                <p class="px-5 py-12 text-center text-sm {{ $muted }}">
                    Tidak ada pengajuan yang menunggu persetujuan.
                </p>
            @else
                {{-- Desktop: tabel --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full min-w-[800px] text-sm" data-testid="approval-table">
                        <thead class="border-b border-slate-200 bg-slate-50 text-left dark:border-slate-800 dark:bg-slate-800/50">
                            <tr class="whitespace-nowrap text-xs font-semibold uppercase tracking-wider {{ $muted }}">
                                <th class="px-5 py-3">Jenis</th>
                                <th class="px-5 py-3">Nomor</th>
                                <th class="px-5 py-3">Sales</th>
                                <th class="px-5 py-3">Outlet</th>
                                <th class="px-5 py-3">Tanggal</th>
                                <th class="px-5 py-3 text-right">Nilai</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($items as $item)
                                @php $late = $isLate($item); @endphp
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="px-5 py-3 font-semibold text-slate-900 dark:text-slate-100">
                                        {{ $item['type_label'] }}
                                    </td>
                                    <td class="px-5 py-3 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">
                                        {{ $item['number'] }}
                                    </td>
                                    <td class="px-5 py-3 text-slate-700 dark:text-slate-300">
                                        {{ $item['submitter'] }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $item['outlet'] }}</span>
                                        @if ($item['outlet_code'])
                                            <span class="ml-1 text-xs {{ $muted }}">{{ $item['outlet_code'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 tabular-nums">
                                        <span class="{{ $late ? 'font-semibold text-red-700 dark:text-red-400' : 'text-slate-700 dark:text-slate-300' }}">
                                            {{ $dateLabel($item['submitted_at']) }}
                                        </span>
                                        <span class="block text-xs {{ $muted }}">{{ $agoLabel($item['submitted_at']) }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">
                                        {{ $item['value'] > 0 ? $rp($item['value']) : '-' }}
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ $item['detail_url'] }}?from=approval"
                                           class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                                           aria-label="Periksa {{ $item['type_label'] }} {{ $item['number'] }}">
                                            Periksa
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: kartu --}}
                <ul class="divide-y divide-slate-100 dark:divide-slate-800 lg:hidden">
                    @foreach ($items as $item)
                        @php $late = $isLate($item); @endphp
                        <li>
                            <a href="{{ $item['detail_url'] }}?from=approval"
                               class="block px-5 py-4 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:ring-blue-500"
                               aria-label="Periksa {{ $item['type_label'] }} {{ $item['number'] }}">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $item['type_label'] }}</span>
                                    @if ($item['value'] > 0)
                                        <span class="shrink-0 tabular-nums text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $rp($item['value']) }}</span>
                                    @endif
                                </div>
                                <p class="mt-0.5 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $item['number'] }}</p>
                                <p class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $item['outlet'] }}</p>
                                <p class="text-sm {{ $muted }}">{{ $item['submitter'] }}</p>
                                <p class="mt-1 text-sm {{ $late ? 'font-semibold text-red-700 dark:text-red-400' : $muted }}">
                                    {{ $dateLabel($item['submitted_at']) }} &middot; {{ $agoLabel($item['submitted_at']) }}
                                </p>
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi --}}
                @if ($items->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $items->links() }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-asm-layout>
