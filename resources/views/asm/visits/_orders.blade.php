{{--
    Take Order & Konsinyasi di kunjungan berjalan: dokumen yang sudah dibuat dari kunjungan ini
    ("Order: SO-... · Rp...", "Titip/Lapor terjual/Retur: KS?-... · Rp...", "Pembayaran: KSP-... · Rp...",
    link ke detail bila milik ASM ini; yang dibatalkan tidak ditampilkan).
    Tombol "Konsinyasi" membuka bottom sheet pilihan Titip, Lapor terjual, Pembayaran, Retur untuk outlet
    ini (tanpa JS: ke halaman asm.visits.consignment).
    Variabel: $visit (berjalan, dengan relasi orders, consignmentDocuments, consignmentPayments),
    $consignmentSummary (opsional; ConsignmentService::outletSummary untuk outlet kunjungan).
--}}
@php
    use App\Enums\ConsignmentStatus;
    use App\Enums\OrderStatus;
    use App\Models\ConsignmentDocument;
    use App\Models\Order;

    $visitOrders = $visit->orders->reject(fn ($o) => $o->status === OrderStatus::Dibatalkan)->sortBy('id');
    $visitDocs = $visit->consignmentDocuments->reject(fn ($d) => $d->status === ConsignmentStatus::Dibatalkan)->sortBy('id');
    $visitPayments = $visit->relationLoaded('consignmentPayments')
        ? $visit->consignmentPayments->reject(fn ($p) => $p->status === ConsignmentStatus::Dibatalkan)->sortBy('id')
        : collect();
    $summary = $consignmentSummary ?? ['products' => 0, 'units' => 0, 'value' => 0, 'billed' => 0, 'paid' => 0, 'pending' => 0, 'receivable' => 0, 'outstanding' => 0];

    $btnOutline = 'inline-flex h-12 w-full items-center justify-center gap-2 rounded-lg border border-blue-800 bg-white px-5 text-base font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-500 dark:bg-slate-900 dark:text-blue-400 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $link = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $dialogOutline = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
@endphp

<div class="space-y-2" x-data="{
        sheet: false,
        trigger: null,
        open(el) {
            this.trigger = el; this.sheet = true;
            document.documentElement.classList.add('overflow-hidden');
            this.$focusDialog(() => this.$refs.sheet);
        },
        close() {
            if (! this.sheet) return;
            this.sheet = false;
            document.documentElement.classList.remove('overflow-hidden');
            this.$focusSafely(this.trigger);
        },
        trap(e) {
            const items = [...this.$refs.sheet.querySelectorAll('a[href], button:not([disabled])')].filter(el => el.offsetParent !== null);
            if (! items.length) return;
            const first = items[0], last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        },
     }" x-on:keydown.escape.window="close()">
    @foreach ($visitOrders as $o)
        <p class="text-sm text-slate-700 dark:text-slate-300">
            Order: <a href="{{ route('asm.orders.show', $o->id) }}" class="{{ $link }} tabular-nums">{{ $o->number }}</a>
            · <span class="font-semibold tabular-nums">{{ Order::rupiah($o->total) }}</span>
            <span class="text-xs font-bold {{ $o->status->textClass() }}">{{ $o->status->label() }}</span>
        </p>
    @endforeach
    @foreach ($visitDocs as $d)
        <p class="text-sm text-slate-700 dark:text-slate-300">
            {{ $d->type->label() }}:
            @if ($d->created_by === auth()->id())
                <a href="{{ route('asm.consignments.documents.show', $d->id) }}" class="{{ $link }} tabular-nums">{{ $d->number }}</a>
            @else
                <span class="tabular-nums">{{ $d->number }}</span>
            @endif
            · <span class="font-semibold tabular-nums">{{ ConsignmentDocument::rupiah($d->total) }}</span>
            <span class="text-xs font-bold {{ $d->status->textClass() }}">{{ $d->status->label() }}</span>
        </p>
    @endforeach
    @foreach ($visitPayments as $p)
        <p class="text-sm text-slate-700 dark:text-slate-300">
            Pembayaran:
            @if ($p->created_by === auth()->id())
                <a href="{{ route('asm.consignments.payments.show', $p->id) }}" class="{{ $link }} tabular-nums">{{ $p->number }}</a>
            @else
                <span class="tabular-nums">{{ $p->number }}</span>
            @endif
            · <span class="font-semibold tabular-nums">{{ ConsignmentDocument::rupiah($p->amount) }}</span>
            <span class="text-xs font-bold {{ $p->status->textClass() }}">{{ $p->status->label() }}</span>
        </p>
    @endforeach
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
        <a href="{{ route('asm.visits.take-order', $visit) }}" class="{{ $btnOutline }}">
            <x-icon name="shopping-cart" />
            {{ $visitOrders->isEmpty() ? 'Take Order' : 'Take Order lagi' }}
        </a>
        <a href="{{ route('asm.visits.consignment', $visit) }}" class="{{ $btnOutline }}" x-on:click.prevent="open($el)" aria-haspopup="dialog">
            <x-icon name="archive-box-arrow-down" />
            Konsinyasi
        </a>
    </div>

    {{-- Bottom sheet: pilihan konsinyasi outlet kunjungan --}}
    <div x-cloak x-show="sheet" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
        <div x-show="sheet" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>
        <div x-ref="sheet" x-show="sheet" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="consignment-sheet-title-{{ $visit->id }}"
             x-on:keydown.tab="trap($event)"
             class="relative flex max-h-[85vh] w-full max-w-lg flex-col overflow-y-auto rounded-t-xl border border-slate-200 bg-white p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:p-6 dark:border-slate-800 dark:bg-slate-900">
            <h2 id="consignment-sheet-title-{{ $visit->id }}" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Konsinyasi</h2>
            <p class="break-words text-sm text-slate-600 dark:text-slate-400">{{ $visit->outlet?->name }}</p>
            @include('asm.consignments._summary', ['summary' => $summary])
            <div class="mt-4">
                @include('asm.consignments._actions', ['outlet' => $visit->outlet_id, 'summary' => $summary, 'visit' => $visit])
            </div>
            <div class="mt-4 flex justify-end">
                <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}">Tutup</button>
            </div>
        </div>
    </div>
</div>
