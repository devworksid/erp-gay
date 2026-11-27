{{--
    Detail pembayaran konsinyasi BERSAMA (ASM & master): ringkasan, bukti (klik untuk memperbesar,
    lewat route terproteksi consignments.payments.proof), tagihan outlet, dialog pembatalan (opsional).
    Dipanggil di dalam layout masing-masing (asm/consignments/payments/show & master/consignments/payment).

    Variabel:
      $payment        : ConsignmentPayment (dengan DETAIL_RELATIONS)
      $summary        : (opsional) ConsignmentService::outletSummary outlet pembayaran
      $backUrl        : URL tombol kembali;  $backLabel: teksnya
      $visitDetailUrl : (opsional) link baris Sumber ke detail kunjungan
      $outletUrl      : (opsional) link nama outlet
      $cancelUrl      : (opsional) form batal; null = tanpa tombol batal (master: read-only)
--}}
@php
    $summary ??= null;
    $visitDetailUrl ??= null;
    $outletUrl ??= null;
    $cancelUrl ??= null;
    use App\Models\ConsignmentDocument;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $row = 'flex justify-between gap-4 px-4 py-2.5 sm:px-5';
    $dt = 'shrink-0 text-slate-500 dark:text-slate-400';
    $dd = 'min-w-0 break-words text-right text-slate-900 dark:text-slate-100';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $textDanger = 'inline-flex min-h-[44px] items-center justify-center rounded px-2 text-sm font-semibold text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 dark:text-red-400 dark:focus-visible:ring-red-400';
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogDanger = $dialogBtn.' bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';

    $visit = $payment->visit;
    $date = $payment->paid_at->locale('id')->isoFormat('dddd, D MMMM YYYY');
@endphp

<div x-data="{
        dialog: false,
        zoom: false,
        reason: '',
        submitting: false,
        trigger: null,
        ask(el) {
            this.trigger = el; this.reason = ''; this.submitting = false; this.dialog = true;
            document.documentElement.classList.add('overflow-hidden');
            this.$focusDialog(() => this.$refs.dialog);
        },
        close() {
            if (this.zoom) { this.zoom = false; return; }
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
    <x-page-header label="TRANSAKSI" :title="$payment->number" :subtitle="$date">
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
            <section aria-labelledby="summary-title" class="{{ $card }} lg:col-span-3">
                <h2 id="summary-title" class="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100">Ringkasan</h2>
                <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Nomor</dt><dd class="{{ $dd }} font-semibold tabular-nums">{{ $payment->number }}</dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Nominal</dt><dd class="{{ $dd }} text-lg font-bold tabular-nums">{{ ConsignmentDocument::rupiah($payment->amount) }}</dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Tanggal bayar</dt><dd class="{{ $dd }}">{{ $date }}</dd></div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Metode</dt><dd class="{{ $dd }} font-semibold {{ $payment->method?->textClass() }}">{{ $payment->method_label }}</dd></div>
                    <div class="{{ $row }}">
                        <dt class="{{ $dt }}">Outlet</dt>
                        <dd class="{{ $dd }}">
                            @if ($outletUrl)
                                <a href="{{ $outletUrl }}" class="{{ $link }}">{{ $payment->outlet?->name }}</a>
                            @else
                                {{ $payment->outlet?->name ?? '-' }}
                            @endif
                            <span class="text-slate-500 dark:text-slate-400">{{ $payment->outlet?->code }}</span>
                        </dd>
                    </div>
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $payment->area?->name }}</dd></div>
                    <div class="{{ $row }}">
                        <dt class="{{ $dt }}">Dibuat oleh</dt>
                        <dd class="{{ $dd }}">{{ $payment->creator?->name }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::clock($payment->created_at) }}</span></dd>
                    </div>
                    @if ($visit)
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Sumber</dt>
                            <dd class="{{ $dd }}">@if ($visitDetailUrl)<a href="{{ $visitDetailUrl }}" class="{{ $link }}">Kunjungan {{ Visit::clock($visit->check_in_at) }}</a>@else Kunjungan {{ Visit::clock($visit->check_in_at) }}@endif</dd>
                        </div>
                    @endif
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Status</dt><dd class="{{ $dd }} font-bold {{ $payment->status->textClass() }}">{{ $payment->status_label }}</dd></div>
                    @if ($payment->validated_at)
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Divalidasi oleh</dt>
                            <dd class="{{ $dd }}">{{ $payment->validator?->name ?? '-' }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::clock($payment->validated_at) }}</span></dd>
                        </div>
                    @endif
                    @if ($payment->rejection_note)
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan ditolak</dt><dd class="{{ $dd }}">{{ $payment->rejection_note }}</dd></div>
                    @endif
                    @if ($payment->cancelled_at)
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Dibatalkan oleh</dt>
                            <dd class="{{ $dd }}">{{ $payment->canceller?->name ?? '-' }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::clock($payment->cancelled_at) }}</span></dd>
                        </div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan batal</dt><dd class="{{ $dd }}">{{ $payment->cancel_reason }}</dd></div>
                    @endif
                    <div class="{{ $row }}"><dt class="{{ $dt }}">Catatan</dt><dd class="{{ $dd }}">{{ $payment->notes ?: '-' }}</dd></div>
                </dl>
                @if ($cancelUrl)
                    <div class="border-t border-slate-200 px-4 py-2 text-right sm:px-5 dark:border-slate-800">
                        <button type="button" class="{{ $textDanger }}" x-on:click="ask($el)">Batalkan pembayaran</button>
                    </div>
                @endif
            </section>

            <div class="space-y-4 lg:col-span-2">
                <section aria-labelledby="proof-title" class="{{ $card }} p-4 sm:p-5">
                    <h2 id="proof-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Bukti pembayaran</h2>
                    @if ($payment->proof_url)
                        <button type="button" x-on:click="zoom = true" class="mt-3 block w-full rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500" aria-label="Perbesar bukti pembayaran">
                            <img src="{{ $payment->proof_url }}" alt="Bukti pembayaran {{ $payment->number }}" loading="lazy" class="max-h-80 w-full rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                        </button>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Klik foto untuk memperbesar.</p>
                    @else
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">Tidak ada bukti.</p>
                    @endif
                </section>

                @if ($summary)
                    <section aria-labelledby="bill-title" class="{{ $card }}">
                        <h2 id="bill-title" class="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100">Tagihan outlet saat ini</h2>
                        <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Tagihan</dt><dd class="{{ $dd }} tabular-nums">{{ ConsignmentDocument::rupiah($summary['billed']) }}</dd></div>
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Dibayar</dt><dd class="{{ $dd }} tabular-nums text-emerald-700 dark:text-emerald-400">{{ ConsignmentDocument::rupiah($summary['paid']) }}</dd></div>
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Sisa</dt><dd class="{{ $dd }} font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ ConsignmentDocument::rupiah($summary['receivable']) }}</dd></div>
                        </dl>
                    </section>
                @endif
            </div>
        </div>
    </x-page-overlap>

    @if ($payment->proof_url)
        <div x-cloak x-show="zoom" x-on:click="zoom = false" role="dialog" aria-modal="true" aria-label="Bukti pembayaran"
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 p-4">
            <img src="{{ $payment->proof_url }}" alt="Bukti pembayaran {{ $payment->number }}" class="max-h-[85vh] max-w-full rounded-lg object-contain">
        </div>
    @endif

    @if ($cancelUrl)
        <div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div x-show="dialog" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>
            <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="payment-cancel-title"
                 x-on:keydown.tab="trap($event)"
                 class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                <form method="POST" action="{{ $cancelUrl }}" x-on:submit="submitting = true">
                    @csrf
                    <h2 id="payment-cancel-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Batalkan pembayaran</h2>
                    <p class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                        Batalkan pembayaran <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $payment->number }}</span>? Data tetap tercatat sebagai dibatalkan.
                    </p>
                    <div class="mt-4">
                        <x-input-label for="payment-cancel-reason" value="Alasan" />
                        <textarea id="payment-cancel-reason" name="reason" rows="3" maxlength="255" required data-dialog-autofocus x-model="reason"
                                  placeholder="Mis. salah input nominal"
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
