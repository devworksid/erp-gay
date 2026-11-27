{{--
    Kasir (ASM): daftar tagihan order & konsinyasi yang perlu dibayar.
    Variabel: $bills, $stats, $filters, $salesOptions, $hasAreas
--}}
@php
    use App\Models\Order;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Kasir" :flash="false">
    <x-page-header label="TRANSAKSI" title="Kasir" subtitle="Catat pembayaran dari outlet.">
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        @unless ($hasAreas)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Anda belum ditugaskan ke area mana pun. Hubungi Master.
            </p>
        @endunless

        @if ($hasAreas)
            {{-- Kartu statistik --}}
            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total Tagihan</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ Order::rupiah($stats['total']) }}</p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Diterima Hari Ini</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ Order::rupiah($stats['received_today']) }}</p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Sisa Piutang</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ Order::rupiah($stats['remaining']) }}</p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Belum Dibayar</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $stats['unpaid_count'] }}</p>
                </div>
            </section>

            {{-- Filter --}}
            <section class="{{ $card }} p-5">
                <form method="get" action="{{ route('asm.kasir.index') }}" class="space-y-4" x-data="{ autoSubmit(el) { el.form.submit(); } }">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
                        <div>
                            <label for="dari" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Dari</label>
                            <input type="date" name="dari" id="dari" value="{{ $filters['dari'] }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        </div>
                        <div>
                            <label for="sampai" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sampai</label>
                            <input type="date" name="sampai" id="sampai" value="{{ $filters['sampai'] }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        </div>
                        <div>
                            <label for="sales" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</label>
                            <select name="sales" id="sales" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                <option value="">Semua Sales</option>
                                @foreach ($salesOptions as $sales)
                                    <option value="{{ $sales->id }}" @selected($filters['sales'] === $sales->id)>{{ $sales->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="jenis" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Jenis</label>
                            <select name="jenis" id="jenis" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                <option value="">Semua</option>
                                <option value="order" @selected($filters['jenis'] === 'order')>Order</option>
                                <option value="konsinyasi" @selected($filters['jenis'] === 'konsinyasi')>Konsinyasi</option>
                            </select>
                        </div>
                        <div>
                            <label for="status" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</label>
                            <select name="status" id="status" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                <option value="belum_bayar" @selected($filters['status'] === 'belum_bayar')>Belum Dibayar</option>
                                <option value="sebagian" @selected($filters['status'] === 'sebagian')>Sebagian</option>
                                <option value="lunas" @selected($filters['status'] === 'lunas')>Lunas</option>
                            </select>
                        </div>
                        <div>
                            <label for="q" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Cari</label>
                            <input type="search" name="q" id="q" value="{{ $filters['q'] }}" placeholder="No. / outlet" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400">
                        </div>
                    </div>
                </form>
            </section>

            {{-- Daftar tagihan --}}
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Daftar Tagihan</h2>
                </div>

                @if ($bills->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">
                        Tidak ada tagihan dalam periode ini.
                    </p>
                @else
                    {{-- Desktop: table --}}
                    <div class="hidden overflow-x-auto lg:block">
                        <table class="w-full text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                <tr>
                                    <th class="px-5 py-3">No. Dokumen</th>
                                    <th class="px-5 py-3">Tanggal</th>
                                    <th class="px-5 py-3">Jenis</th>
                                    <th class="px-5 py-3">Outlet</th>
                                    <th class="px-5 py-3">Sales</th>
                                    <th class="px-5 py-3 text-right">Total</th>
                                    <th class="px-5 py-3 text-right">Dibayar</th>
                                    <th class="px-5 py-3 text-right">Sisa</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="w-12 px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($bills as $bill)
                                    @php
                                        $statusColors = [
                                            'belum_bayar' => 'text-red-700 dark:text-red-400',
                                            'sebagian' => 'text-amber-700 dark:text-amber-400',
                                            'lunas' => 'text-emerald-700 dark:text-emerald-400',
                                        ];
                                        $statusLabels = [
                                            'belum_bayar' => 'Belum Dibayar',
                                            'sebagian' => 'Sebagian',
                                            'lunas' => 'Lunas',
                                        ];
                                    @endphp
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                        <td class="px-5 py-3 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $bill->doc_number }}</td>
                                        <td class="px-5 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ \Carbon\Carbon::parse($bill->doc_date)->locale('id')->isoFormat('D MMM') }}</td>
                                        <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ ucfirst($bill->type) }}</td>
                                        <td class="px-5 py-3">
                                            <span class="font-medium text-slate-900 dark:text-slate-100">{{ $bill->outlet_name }}</span>
                                            <span class="text-xs text-slate-500 dark:text-slate-400"> · {{ $bill->outlet_code }}</span>
                                        </td>
                                        <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $bill->sales_name }}</td>
                                        <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($bill->total) }}</td>
                                        <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ Order::rupiah($bill->paid_amount) }}</td>
                                        <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($bill->remaining) }}</td>
                                        <td class="px-5 py-3 font-semibold {{ $statusColors[$bill->payment_status] }}">{{ $statusLabels[$bill->payment_status] }}</td>
                                        <td class="px-5 py-3">
                                            <a href="{{ route('asm.kasir.show', ['type' => $bill->type, 'id' => $bill->type === 'order' ? $bill->id : $bill->outlet_id]) }}" class="text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                                                <x-icon name="chevron-right" />
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Mobile: cards --}}
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800 lg:hidden">
                        @foreach ($bills as $bill)
                            @php
                                $statusColors = [
                                    'belum_bayar' => 'text-red-700 dark:text-red-400',
                                    'sebagian' => 'text-amber-700 dark:text-amber-400',
                                    'lunas' => 'text-emerald-700 dark:text-emerald-400',
                                ];
                                $statusLabels = [
                                    'belum_bayar' => 'Belum Dibayar',
                                    'sebagian' => 'Sebagian',
                                    'lunas' => 'Lunas',
                                ];
                            @endphp
                            <li class="px-5 py-4">
                                <a href="{{ route('asm.kasir.show', ['type' => $bill->type, 'id' => $bill->type === 'order' ? $bill->id : $bill->outlet_id]) }}" class="block space-y-1">
                                    <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $bill->doc_number }}</p>
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $bill->outlet_name }}</p>
                                    <p class="text-sm text-slate-600 dark:text-slate-400">
                                        {{ ucfirst($bill->type) }} · {{ \Carbon\Carbon::parse($bill->doc_date)->locale('id')->isoFormat('D MMM') }} · {{ $bill->sales_name }}
                                    </p>
                                    <p class="text-sm">
                                        <span class="font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($bill->remaining) }}</span>
                                        <span class="text-slate-500 dark:text-slate-400"> sisa dari {{ Order::rupiah($bill->total) }}</span>
                                    </p>
                                    <p class="text-sm font-semibold {{ $statusColors[$bill->payment_status] }}">{{ $statusLabels[$bill->payment_status] }}</p>
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    {{-- Pagination --}}
                    @if ($bills->hasPages())
                        <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                            {{ $bills->links() }}
                        </div>
                    @endif
                @endif
            </section>
        @endif
    </x-page-overlap>
</x-asm-layout>
