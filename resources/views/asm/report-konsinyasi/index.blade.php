{{--
    Report Konsinyasi (ASM): daftar dokumen Lapor di area ASM.
    ASM bisa menyetujui/menolak laporan Sales; laporan buatan ASM langsung disetujui.
    Variabel: $reports, $summary, $filters, $sales
--}}
@php
    use App\Enums\ConsignmentStatus;
    use App\Models\ConsignmentDocument;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';

    $statusOptions = [
        ['value' => ConsignmentStatus::MenungguValidasi->value, 'label' => 'Menunggu'],
        ['value' => ConsignmentStatus::Tervalidasi->value, 'label' => 'Disetujui'],
        ['value' => ConsignmentStatus::Ditolak->value, 'label' => 'Ditolak'],
    ];

    $statusClass = fn (?ConsignmentStatus $s) => match ($s) {
        ConsignmentStatus::MenungguValidasi => 'text-amber-700 dark:text-amber-400',
        ConsignmentStatus::Tervalidasi      => 'text-emerald-700 dark:text-emerald-400',
        ConsignmentStatus::Ditolak          => 'text-red-700 dark:text-red-400',
        default                             => 'text-slate-700 dark:text-slate-300',
    };
    $statusLabel = fn (?ConsignmentStatus $s) => match ($s) {
        ConsignmentStatus::MenungguValidasi => 'Menunggu',
        ConsignmentStatus::Tervalidasi      => 'Disetujui',
        ConsignmentStatus::Ditolak          => 'Ditolak',
        default                             => '-',
    };
@endphp

<x-asm-layout title="Report Konsinyasi" :flash="false">
    <x-page-header label="KONSINYASI" title="Report Konsinyasi" subtitle="Laporan barang konsinyasi terjual dari outlet di area Anda.">
        <x-slot:actions>
            <x-page-header-button variant="primary" :href="route('asm.consignments.report.create')">Buat Laporan</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        {{-- Kartu ringkasan --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Menunggu Persetujuan</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $summary['pending'] }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Nilai Terjual</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($summary['total_sold']) }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Nominal Diterima</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ ConsignmentDocument::rupiah($summary['total_paid']) }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Ditolak</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $summary['rejected'] }}</p>
            </div>
        </section>

        {{-- Filter --}}
        <section class="{{ $card }} p-4 sm:p-5"
                 x-data="{
                     search: @js($filters['search'] ?? ''),
                     debounceTimer: null,
                     autoSubmit(el) { el.form.submit(); },
                     debounceSubmit() {
                         clearTimeout(this.debounceTimer);
                         this.debounceTimer = setTimeout(() => this.$refs.form.submit(), 400);
                     },
                 }">
            <form x-ref="form" method="get" action="{{ route('asm.report-konsinyasi.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="f-date-start" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Dari</label>
                    <input type="date" id="f-date-start" name="date_start" value="{{ $filters['dateStart'] }}"
                           x-on:change="autoSubmit($el)"
                           class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div>
                    <label for="f-date-end" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sampai</label>
                    <input type="date" id="f-date-end" name="date_end" value="{{ $filters['dateEnd'] }}"
                           x-on:change="autoSubmit($el)"
                           class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div>
                    <label for="f-sales" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Pembuat</label>
                    <select id="f-sales" name="created_by" x-on:change="autoSubmit($el)"
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        <option value="">Semua</option>
                        @foreach ($sales as $s)
                            <option value="{{ $s->id }}" @selected($filters['createdBy'] == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="f-status" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</label>
                    <select id="f-status" name="status" x-on:change="autoSubmit($el)"
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        @foreach ($statusOptions as $opt)
                            <option value="{{ $opt['value'] }}" @selected($filters['status'] === $opt['value'])>{{ $opt['label'] }}</option>
                        @endforeach
                        <option value="semua" @selected($filters['status'] === 'semua')>Semua</option>
                    </select>
                </div>
                <div>
                    <label for="f-search" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Cari</label>
                    <input type="search" id="f-search" name="search" x-model="search"
                           x-on:input="debounceSubmit()"
                           value="{{ $filters['search'] }}"
                           placeholder="No. laporan / outlet"
                           class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400">
                </div>
            </form>
        </section>

        {{-- Daftar laporan --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Daftar Laporan</h2>
            </div>

            @if ($reports->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada laporan untuk filter ini.</p>
            @else
                {{-- Desktop: tabel --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3">No. Laporan</th>
                                <th class="px-5 py-3">Tanggal</th>
                                <th class="px-5 py-3">Pembuat</th>
                                <th class="px-5 py-3">Outlet</th>
                                <th class="px-5 py-3 text-right">Nilai Terjual</th>
                                <th class="px-5 py-3 text-right">Nominal Bayar</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="w-12 px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($reports as $report)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="px-5 py-3 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $report->number }}</td>
                                    <td class="px-5 py-3 tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ $report->document_date instanceof \DateTimeInterface
                                            ? \Carbon\Carbon::instance($report->document_date)->locale('id')->isoFormat('D MMM YYYY')
                                            : $report->document_date }}
                                    </td>
                                    <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $report->creator?->name ?? '-' }}</td>
                                    <td class="px-5 py-3">
                                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $report->outlet?->name ?? '-' }}</span>
                                        <span class="text-xs text-slate-500 dark:text-slate-400"> · {{ $report->outlet?->code }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($report->total) }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ (int) $report->payment_amount > 0 ? ConsignmentDocument::rupiah($report->payment_amount) : 'Belum dibayar' }}
                                    </td>
                                    <td class="px-5 py-3 font-semibold {{ $statusClass($report->status) }}">{{ $statusLabel($report->status) }}</td>
                                    <td class="px-5 py-3">
                                        <a href="{{ route('asm.report-konsinyasi.show', $report) }}"
                                           class="text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                                            <x-icon name="chevron-right" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: kartu --}}
                <ul class="divide-y divide-slate-100 dark:divide-slate-800 lg:hidden">
                    @foreach ($reports as $report)
                        <li class="px-5 py-4">
                            <a href="{{ route('asm.report-konsinyasi.show', $report) }}" class="block space-y-1">
                                <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $report->number }}</p>
                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $report->outlet?->name ?? '-' }}</p>
                                <p class="text-sm text-slate-600 dark:text-slate-400">
                                    {{ $report->creator?->name ?? '-' }} ·
                                    {{ $report->document_date instanceof \DateTimeInterface
                                        ? \Carbon\Carbon::instance($report->document_date)->locale('id')->isoFormat('D MMM YYYY')
                                        : $report->document_date }}
                                </p>
                                <div class="flex justify-between gap-2 text-sm">
                                    <span class="font-semibold text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($report->total) }}</span>
                                    <span class="text-slate-500 dark:text-slate-400">{{ (int) $report->payment_amount > 0 ? 'Bayar: '.ConsignmentDocument::rupiah($report->payment_amount) : 'Belum dibayar' }}</span>
                                </div>
                                <p class="text-sm font-semibold {{ $statusClass($report->status) }}">{{ $statusLabel($report->status) }}</p>
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi --}}
                @if ($reports->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $reports->links() }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-asm-layout>
