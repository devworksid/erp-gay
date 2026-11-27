{{--
    Detail dokumen konsinyasi BERSAMA (ASM & master): titip, lapor terjual, retur.
    Ringkasan, item (kondisi per item untuk retur), dialog pembatalan (opsional).
    Dipanggil di dalam layout masing-masing (asm/consignments/show & master/consignments/document).

    Variabel:
      $document       : ConsignmentDocument (dengan DETAIL_RELATIONS)
      $backUrl        : URL tombol kembali;  $backLabel: teksnya
      $visitDetailUrl : (opsional) link baris Sumber ke detail kunjungan
      $outletUrl      : (opsional) link nama outlet
      $cancelUrl      : (opsional) form batal; null = tanpa tombol batal (master: read-only)
--}}
@php
    $visitDetailUrl ??= null;
    $outletUrl ??= null;
    $cancelUrl ??= null;
    use App\Enums\ConsignmentDocumentType;
    use App\Models\ConsignmentDocument;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $row = 'flex justify-between gap-4 px-4 py-2.5 sm:px-5';
    $dt = 'shrink-0 text-slate-500 dark:text-slate-400';
    $dd = 'min-w-0 break-words text-right text-slate-900 dark:text-slate-100';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $textDanger = 'inline-flex min-h-[44px] items-center justify-center rounded px-2 text-sm font-semibold text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 dark:text-red-400 dark:focus-visible:ring-red-400';
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogDanger = $dialogBtn.' bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';

    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $visit = $document->visit;
    $date = $document->document_date->locale('id')->isoFormat('dddd, D MMMM YYYY');
    $at = fn ($t) => $t ? ConsignmentDocument::clock($t) : '-';
    $isRetur = $document->type === ConsignmentDocumentType::Retur;
    $typeLower = mb_strtolower($document->type_label);
    $itemsTitle = match ($document->type) {
        ConsignmentDocumentType::Titip => 'Item dititipkan',
        ConsignmentDocumentType::Lapor => 'Item terjual',
        ConsignmentDocumentType::Retur => 'Item diretur',
    };
    $totalLabel = $document->type === ConsignmentDocumentType::Lapor ? 'Total tagihan' : 'Nilai';
@endphp

<div x-data="{
        dialog: false,
        reason: '',
        submitting: false,
        trigger: null,
        ask(el) {
            this.trigger = el; this.reason = ''; this.submitting = false; this.dialog = true;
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
            const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), textarea')].filter(el => el.offsetParent !== null);
            if (! items.length) return;
            const first = items[0], last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        },
     }" x-on:keydown.escape.window="close()">
    <x-page-header label="TRANSAKSI" :title="$document->number" :subtitle="$date">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">{{ $backLabel }}</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $errors->first() }}</div>
        @endif

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
            {{-- Ringkasan --}}
            <section aria-labelledby="summary-title" class="{{ $card }} lg:col-span-2">
                <h2 id="summary-title" class="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100">Ringkasan</h2>
                <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Nomor</dt><dd class="{{ $dd }} font-semibold tabular-nums">{{ $document->number }}</dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Jenis</dt><dd class="{{ $dd }} font-bold {{ $document->type->textClass() }}">{{ $document->type_label }}</dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Tanggal</dt><dd class="{{ $dd }}">{{ $date }}</dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Outlet</dt><dd class="{{ $dd }}">@if ($outletUrl)<a href="{{ $outletUrl }}" class="{{ $link }}">{{ $document->outlet?->name }}</a>@else{{ $document->outlet?->name }}@endif <span class="text-slate-500 dark:text-slate-400">{{ $document->outlet?->code }}</span></dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $document->area?->name }}</dd></div>
                    <div class="{{ $row }}">
                        <dt class="{{ $dt }}">Dibuat oleh</dt>
                        <dd class="{{ $dd }}">{{ $document->creator?->name }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ $at($document->created_at) }}</span></dd>
                    </div>
                    @if ($visit)
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Sumber</dt>
                            <dd class="{{ $dd }}">
                                @if ($visitDetailUrl)
                                    <a href="{{ $visitDetailUrl }}" class="{{ $link }}">Kunjungan {{ Visit::clock($visit->check_in_at) }}</a>
                                @else
                                    Kunjungan {{ Visit::clock($visit->check_in_at) }}
                                @endif
                            </dd>
                        </div>
                    @endif
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Status</dt><dd class="{{ $dd }} font-bold {{ $document->status->textClass() }}">{{ $document->status_label }}</dd></div>
                    @if ($document->validated_at)
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Divalidasi oleh</dt>
                            <dd class="{{ $dd }}">{{ $document->validator?->name ?? '-' }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::clock($document->validated_at) }}</span></dd>
                        </div>
                    @endif
                    @if ($document->rejection_note)
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan ditolak</dt><dd class="{{ $dd }}">{{ $document->rejection_note }}</dd></div>
                    @endif
                    @if ($document->cancelled_at)
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Dibatalkan oleh</dt>
                            <dd class="{{ $dd }}">{{ $document->canceller?->name ?? '-' }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::clock($document->cancelled_at) }}</span></dd>
                        </div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan batal</dt><dd class="{{ $dd }}">{{ $document->cancel_reason }}</dd></div>
                    @endif
                    @if ($isRetur)
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan retur</dt><dd class="{{ $dd }}">{{ $document->reason ?: '-' }}</dd></div>
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Kembali ke stok</dt>
                            <dd class="{{ $dd }} tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($document->items->filter(fn ($i) => $i->condition?->value === 'baik')->sum('quantity')) }} unit</dd>
                        </div>
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Rusak (kerugian)</dt>
                            <dd class="{{ $dd }} tabular-nums text-red-700 dark:text-red-400">{{ $num($document->items->filter(fn ($i) => $i->condition?->value === 'rusak')->sum('quantity')) }} unit · {{ ConsignmentDocument::rupiah($document->loss_total) }}</dd>
                        </div>
                    @else
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Catatan</dt><dd class="{{ $dd }}">{{ $document->notes ?: '-' }}</dd></div>
                    @endif
                </dl>
                @if ($cancelUrl)
                    <div class="border-t border-slate-200 px-4 py-2 text-right sm:px-5 dark:border-slate-800">
                        <button type="button" class="{{ $textDanger }}" x-on:click="ask($el)">Batalkan {{ $typeLower }}</button>
                    </div>
                @endif
            </section>

            {{-- Item --}}
            <section aria-labelledby="items-title" class="{{ $card }} lg:col-span-3">
                <div class="flex items-baseline justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                    <h2 id="items-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $itemsTitle }}</h2>
                    <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ $num($document->items->count()) }} produk · {{ $num($document->items->sum('quantity')) }} unit</span>
                </div>

                {{-- Desktop --}}
                <div class="hidden overflow-x-auto sm:block">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-5">Produk</th>
                                <th scope="col" class="{{ $th }} text-right">Jumlah</th>
                                <th scope="col" class="{{ $th }} text-right">Harga titip</th>
                                @if ($document->type === ConsignmentDocumentType::Retur)
                                    <th scope="col" class="{{ $th }}">Kondisi</th>
                                @endif
                                <th scope="col" class="{{ $th }} pr-5 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($document->items as $item)
                                <tr>
                                    <td class="py-3 pl-5 pr-3">
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $item->product?->name ?? '-' }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item->product?->sku }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($item->quantity) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ ConsignmentDocument::rupiah($item->unit_price) }}</td>
                                    @if ($document->type === ConsignmentDocumentType::Retur)
                                        <td class="whitespace-nowrap px-3 py-3 font-semibold {{ $item->condition?->textClass() }}">{{ $item->condition?->label() ?? '-' }}</td>
                                    @endif
                                    <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($item->line_total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-slate-200 dark:border-slate-800">
                                <th scope="row" colspan="{{ $document->type === ConsignmentDocumentType::Retur ? 4 : 3 }}" class="py-3 pl-5 pr-3 text-right text-sm font-semibold text-slate-700 dark:text-slate-300">{{ $totalLabel }}</th>
                                <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right text-base font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($document->total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {{-- Mobile --}}
                <ul class="divide-y divide-slate-100 sm:hidden dark:divide-slate-800">
                    @foreach ($document->items as $item)
                        <li class="flex justify-between gap-3 px-4 py-3 text-sm">
                            <span class="min-w-0">
                                <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $item->product?->name ?? '-' }}</span>
                                <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $num($item->quantity) }} × {{ ConsignmentDocument::rupiah($item->unit_price) }}</span>
                                @if ($isRetur)
                                    <span class="block text-xs font-bold {{ $item->condition?->textClass() }}">{{ $item->condition?->label() ?? '-' }}</span>
                                @endif
                            </span>
                            <span class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($item->line_total) }}</span>
                        </li>
                    @endforeach
                    <li class="flex justify-between gap-3 px-4 py-3 text-base font-bold text-slate-900 dark:text-slate-100">
                        <span>{{ $totalLabel }}</span><span class="tabular-nums">{{ ConsignmentDocument::rupiah($document->total) }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </x-page-overlap>

    @if ($cancelUrl)
        <div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div x-show="dialog" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>
            <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="titip-cancel-title"
                 x-on:keydown.tab="trap($event)"
                 class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                <form method="POST" action="{{ $cancelUrl }}" x-on:submit="submitting = true">
                    @csrf
                    <h2 id="titip-cancel-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Batalkan {{ $typeLower }}</h2>
                    <p class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                        Batalkan {{ $typeLower }} <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $document->number }}</span>? Dokumen tetap tercatat sebagai dibatalkan.
                    </p>
                    <div class="mt-4">
                        <x-input-label for="titip-cancel-reason" value="Alasan" />
                        <textarea id="titip-cancel-reason" name="reason" rows="3" maxlength="255" required data-dialog-autofocus x-model="reason"
                                  placeholder="Mis. outlet menolak titipan"
                                  class="mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500"></textarea>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Kembali</button>
                        <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting || ! reason.trim()"
                                x-text="submitting ? 'Memproses...' : 'Ya, batalkan'"></button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
