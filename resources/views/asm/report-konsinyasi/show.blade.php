{{--
    Detail Laporan Konsinyasi (ASM): info, item, pembayaran, tombol Setujui/Tolak.
    Variabel: $document (ConsignmentDocument dengan DETAIL_RELATIONS, type=lapor)
--}}
@php
    use App\Enums\ConsignmentDocumentType;
    use App\Enums\ConsignmentStatus;
    use App\Models\ConsignmentDocument;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $row = 'flex justify-between gap-4 px-4 py-2.5 sm:px-5';
    $dt = 'shrink-0 text-slate-500 dark:text-slate-400';
    $dd = 'min-w-0 break-words text-right text-slate-900 dark:text-slate-100';

    $isPending = $document->status === ConsignmentStatus::MenungguValidasi;
    $isApproved = $document->status === ConsignmentStatus::Tervalidasi;
    $isRejected = $document->status === ConsignmentStatus::Ditolak;

    $statusClass = match ($document->status) {
        ConsignmentStatus::MenungguValidasi => 'text-amber-700 dark:text-amber-400',
        ConsignmentStatus::Tervalidasi      => 'text-emerald-700 dark:text-emerald-400',
        ConsignmentStatus::Ditolak          => 'text-red-700 dark:text-red-400',
        default                             => 'text-slate-700 dark:text-slate-300',
    };
    $statusLabel = match ($document->status) {
        ConsignmentStatus::MenungguValidasi => 'Menunggu Persetujuan',
        ConsignmentStatus::Tervalidasi      => 'Disetujui',
        ConsignmentStatus::Ditolak          => 'Ditolak',
        default                             => '-',
    };

    $documentDate = $document->document_date instanceof \DateTimeInterface
        ? \Carbon\CarbonImmutable::instance($document->document_date)->locale('id')->isoFormat('dddd, D MMMM YYYY')
        : $document->document_date;

    $paidAtFormatted = $document->paid_at instanceof \DateTimeInterface
        ? \Carbon\CarbonImmutable::instance($document->paid_at)->locale('id')->isoFormat('D MMMM YYYY')
        : $document->paid_at;

    $proofExt = $document->payment_proof_path ? strtolower(pathinfo($document->payment_proof_path, PATHINFO_EXTENSION)) : null;
    $proofIsImage = in_array($proofExt, ['jpg', 'jpeg', 'png']);
@endphp

<x-asm-layout title="Detail Laporan" :flash="false">
    <div x-data="{
            approveDialog: false,
            rejectDialog: false,
            rejectNote: '',
            submitting: false,
            trigger: null,
            proofModal: false,
            askApprove(el) {
                this.trigger = el; this.submitting = false; this.approveDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.approveDialog);
            },
            askReject(el) {
                this.trigger = el; this.rejectNote = ''; this.submitting = false; this.rejectDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.rejectDialog);
            },
            closeApprove() {
                if (! this.approveDialog || this.submitting) return;
                this.approveDialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            closeReject() {
                if (! this.rejectDialog || this.submitting) return;
                this.rejectDialog = false; this.rejectNote = '';
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            openProof() { this.proofModal = true; document.documentElement.classList.add('overflow-hidden'); },
            closeProof() { this.proofModal = false; document.documentElement.classList.remove('overflow-hidden'); },
            trap(e, dialogRef) {
                const items = [...dialogRef.querySelectorAll('button:not([disabled]), input, textarea')].filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }" x-on:keydown.escape.window="closeApprove(); closeReject(); closeProof();">

        <x-page-header label="KONSINYASI" title="Detail Laporan" :subtitle="$document->number">
            <x-slot:actions>
                @if ($isPending)
                    <x-page-header-button x-on:click="askApprove($el)" variant="primary">Setujui</x-page-header-button>
                    <x-page-header-button x-on:click="askReject($el)" variant="outline">Tolak</x-page-header-button>
                @endif
                <x-page-header-button variant="outline" :href="route('asm.report-konsinyasi.index')">Kembali</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="grid gap-4 lg:grid-cols-5">
                {{-- Ringkasan --}}
                <section aria-labelledby="report-summary" class="{{ $card }} lg:col-span-2">
                    <h2 id="report-summary" class="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100">Ringkasan</h2>
                    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Nomor</dt><dd class="{{ $dd }} font-semibold tabular-nums font-mono text-blue-700 dark:text-blue-400">{{ $document->number }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Tanggal</dt><dd class="{{ $dd }}">{{ $documentDate }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Pembuat</dt><dd class="{{ $dd }} font-semibold">{{ $document->creator?->name ?? '-' }}</dd></div>
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Outlet</dt>
                            <dd class="{{ $dd }}">
                                {{ $document->outlet?->name ?? '-' }}
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $document->outlet?->code }} · {{ $document->area?->name }}</span>
                            </dd>
                        </div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Status</dt><dd class="{{ $dd }} font-bold {{ $statusClass }}">{{ $statusLabel }}</dd></div>
                        @if ($document->validated_at)
                            <div class="{{ $row }}">
                                <dt class="{{ $dt }}">{{ $isApproved ? 'Disetujui oleh' : 'Ditolak oleh' }}</dt>
                                <dd class="{{ $dd }}">
                                    {{ $document->validator?->name ?? '-' }}
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::clock($document->validated_at) }}</span>
                                </dd>
                            </div>
                        @endif
                        @if ($document->rejection_note)
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan ditolak</dt><dd class="{{ $dd }} text-red-700 dark:text-red-400">{{ $document->rejection_note }}</dd></div>
                        @endif
                        @if ($document->notes)
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Catatan</dt><dd class="{{ $dd }}">{{ $document->notes }}</dd></div>
                        @endif
                    </dl>
                </section>

                {{-- Item terjual --}}
                <section aria-labelledby="report-items" class="{{ $card }} lg:col-span-3">
                    <div class="flex items-baseline justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                        <h2 id="report-items" class="text-base font-semibold text-slate-900 dark:text-slate-100">Item Terjual</h2>
                        <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ $document->items->count() }} produk</span>
                    </div>

                    {{-- Desktop --}}
                    <div class="hidden overflow-x-auto sm:block">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800">
                                    <th class="px-5 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Produk</th>
                                    <th class="px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jumlah</th>
                                    <th class="px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Harga</th>
                                    <th class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($document->items as $item)
                                    <tr>
                                        <td class="py-3 pl-5 pr-3">
                                            <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $item->product?->name ?? '-' }}</p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item->product?->sku }}</p>
                                        </td>
                                        <td class="px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ number_format($item->quantity, 0, ',', '.') }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ ConsignmentDocument::rupiah($item->unit_price) }}</td>
                                        <td class="py-3 pl-3 pr-5 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($item->line_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-slate-200 dark:border-slate-800">
                                    <th scope="row" colspan="3" class="py-3 pl-5 pr-3 text-right text-sm font-semibold text-slate-700 dark:text-slate-300">Total Terjual</th>
                                    <td class="py-3 pl-3 pr-5 text-right text-base font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($document->total) }}</td>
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
                                    <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">
                                        {{ number_format($item->quantity, 0, ',', '.') }} × {{ ConsignmentDocument::rupiah($item->unit_price) }}
                                    </span>
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($item->line_total) }}</span>
                            </li>
                        @endforeach
                        <li class="flex justify-between gap-3 px-4 py-3 text-base font-bold text-slate-900 dark:text-slate-100">
                            <span>Total Terjual</span>
                            <span class="tabular-nums">{{ ConsignmentDocument::rupiah($document->total) }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            {{-- Pembayaran --}}
            @if ($document->type === ConsignmentDocumentType::Lapor)
                @php
                    $paidAmount = (int) $document->payment_amount;
                    $unpaidAmount = max(0, (int) $document->total - $paidAmount);
                @endphp
                <section class="{{ $card }} p-4 sm:p-5">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Pembayaran</h2>
                    <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Nominal Dibayar</dt>
                            <dd class="mt-0.5 text-lg font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($paidAmount) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Sisa Menjadi Piutang</dt>
                            <dd class="mt-0.5 text-lg font-bold tabular-nums {{ $unpaidAmount > 0 ? 'text-amber-800 dark:text-amber-400' : 'text-emerald-800 dark:text-emerald-400' }}">
                                {{ $unpaidAmount > 0 ? ConsignmentDocument::rupiah($unpaidAmount) : 'Lunas' }}
                            </dd>
                        </div>
                        @if ($unpaidAmount > 0)
                            <div class="sm:col-span-2">
                                <dd class="text-xs text-slate-500 dark:text-slate-400">{{ $paidAmount > 0 ? 'Sisa nilai terjual' : 'Belum ada pembayaran; seluruh nilai terjual' }} menjadi piutang outlet dan dilunasi lewat halaman Kasir.</dd>
                            </div>
                        @endif
                        @if ($paidAmount > 0)
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Tanggal Pembayaran</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ $paidAtFormatted ?? '-' }}</dd>
                        </div>
                        @endif
                        @if ($document->payment_notes)
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500 dark:text-slate-400">Catatan Pembayaran</dt>
                                <dd class="mt-0.5 text-slate-700 dark:text-slate-300">{{ $document->payment_notes }}</dd>
                            </div>
                        @endif
                        @if ($paidAmount > 0 && $document->payment_proof_path)
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500 dark:text-slate-400">Bukti Pembayaran</dt>
                                <dd class="mt-1.5">
                                    @if ($proofIsImage)
                                        <button type="button" x-on:click="openProof()"
                                                class="rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                                            <img src="{{ route('asm.report-konsinyasi.payment-proof', $document) }}"
                                                 alt="Bukti pembayaran {{ $document->number }}"
                                                 class="max-h-48 w-auto rounded-lg border border-slate-200 dark:border-slate-700">
                                        </button>
                                    @else
                                        <a href="{{ route('asm.report-konsinyasi.payment-proof', $document) }}"
                                           target="_blank" rel="noopener"
                                           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                            <x-icon name="document" class="h-4 w-4" />
                                            Buka PDF
                                        </a>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>
                </section>
            @endif
        </x-page-overlap>

        {{-- Dialog Setujui --}}
        <template x-if="approveDialog">
            <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="approve-title">
                <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-slate-900/75 transition-opacity dark:bg-slate-950/90" x-on:click="closeApprove()"></div>
                    <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>
                    <div class="inline-block w-full max-w-md transform overflow-hidden rounded-xl bg-white text-left align-bottom shadow-xl transition-all dark:bg-slate-900 sm:my-8 sm:align-middle"
                         x-ref="approveDialog" x-on:keydown.tab="trap($event, $refs.approveDialog)">
                        <form method="post" action="{{ route('asm.report-konsinyasi.approve', $document) }}" x-on:submit="submitting = true">
                            @csrf
                            <div class="p-6">
                                <h3 id="approve-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Setujui Laporan</h3>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                    Setujui laporan <span class="font-mono font-semibold">{{ $document->number }}</span>?
                                    Stok konsinyasi outlet akan dikurangi dan tagihan <span class="font-semibold">{{ ConsignmentDocument::rupiah($document->total) }}</span> tercatat.
                                    @if ((int) $document->payment_amount > 0)
                                        Pembayaran <span class="font-semibold">{{ ConsignmentDocument::rupiah($document->payment_amount) }}</span> akan tercatat di Kasir.
                                    @else
                                        Belum ada pembayaran; seluruh nilai menjadi piutang.
                                    @endif
                                </p>
                            </div>
                            <div class="flex gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <button type="button" x-on:click="closeApprove()" :disabled="submitting"
                                        class="flex-1 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                    Batal
                                </button>
                                <button type="submit" :disabled="submitting"
                                        class="flex-1 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-emerald-600 dark:hover:bg-emerald-500">
                                    <span x-show="! submitting">Setujui</span>
                                    <span x-show="submitting">Memproses...</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>

        {{-- Dialog Tolak --}}
        <template x-if="rejectDialog">
            <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="reject-title">
                <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-slate-900/75 transition-opacity dark:bg-slate-950/90" x-on:click="closeReject()"></div>
                    <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>
                    <div class="inline-block w-full max-w-md transform overflow-hidden rounded-xl bg-white text-left align-bottom shadow-xl transition-all dark:bg-slate-900 sm:my-8 sm:align-middle"
                         x-ref="rejectDialog" x-on:keydown.tab="trap($event, $refs.rejectDialog)">
                        <form method="post" action="{{ route('asm.report-konsinyasi.reject', $document) }}" x-on:submit="submitting = true">
                            @csrf
                            <div class="p-6">
                                <h3 id="reject-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Tolak Laporan</h3>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                    Tolak laporan <span class="font-mono font-semibold">{{ $document->number }}</span>? Stok dan pembayaran tidak akan berubah.
                                </p>
                                <div class="mt-4">
                                    <label for="note" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                                        Alasan penolakan <span class="text-red-600">*</span>
                                    </label>
                                    <textarea id="note" name="note" rows="4" required maxlength="500" x-model="rejectNote"
                                              placeholder="Jelaskan alasan penolakan..."
                                              class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400"></textarea>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Maksimal 500 karakter</p>
                                    @error('note')
                                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                            <div class="flex gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <button type="button" x-on:click="closeReject()" :disabled="submitting"
                                        class="flex-1 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                    Batal
                                </button>
                                <button type="submit" :disabled="submitting || rejectNote.trim() === ''"
                                        class="flex-1 rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-red-600 dark:hover:bg-red-500">
                                    <span x-show="! submitting">Tolak</span>
                                    <span x-show="submitting">Memproses...</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>

        {{-- Modal bukti (gambar) --}}
        @if ($proofIsImage && $document->payment_proof_path)
            <template x-if="proofModal">
                <div class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Bukti pembayaran">
                    <div class="absolute inset-0 bg-slate-900/90" x-on:click="closeProof()"></div>
                    <div class="relative z-10 max-h-full max-w-3xl">
                        <button type="button" x-on:click="closeProof()"
                                class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-slate-900 shadow hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700">
                            ✕
                        </button>
                        <img src="{{ route('asm.report-konsinyasi.payment-proof', $document) }}"
                             alt="Bukti pembayaran {{ $document->number }}"
                             class="max-h-screen w-auto rounded-lg shadow-xl">
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-asm-layout>
