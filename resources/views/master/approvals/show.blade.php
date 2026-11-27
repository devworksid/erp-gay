{{--
    Tinjau satu pengajuan. $handler (ApprovalHandler), $subject (model), $item (ApprovalItem),
    $detail (data tambahan dari handler), $logs (approval_logs item ini).
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $dd = 'mt-1 min-w-0 break-words text-sm font-medium text-slate-900 dark:text-slate-100';
    $muted = 'text-slate-500 dark:text-slate-400';

    $local = fn ($dt) => $dt?->copy()->timezone('Asia/Jakarta')->locale('id');
    $dateTime = fn ($dt) => $dt ? $local($dt)->isoFormat('D MMM YYYY, HH.mm') : '-';
    $date = fn ($dt) => $dt ? $local($dt)->isoFormat('D MMM YYYY') : '-';

    $btn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-5 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-slate-900';
    $btnApprove = $btn.' bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 dark:focus-visible:ring-emerald-400';
    $btnReject = $btn.' border border-red-300 bg-white text-red-700 hover:bg-red-50 focus-visible:ring-red-600 dark:border-red-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950 dark:focus-visible:ring-red-400';

    $title = $handler->label();
    $subtitle = 'Diajukan oleh '.($item->submitter ?? '-').($item->submitter_role ? ' ('.$item->submitter_role.')' : '').' · '.$date($item->submitted_at);
    $reopenReject = $errors->has('note');
@endphp

<x-master-layout :title="$title" :breadcrumbs="[
    ['label' => 'Approval', 'url' => route('master.approvals.index')],
    ['label' => $title],
]" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'approve',
            trigger: null,
            submitting: false,
            note: @js(old('note', '')),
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
                this.$focusSafely(this.trigger, { fallback: () => this.$refs.rejectButton });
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
         @if ($reopenReject && $item->isPending()) x-init="$nextTick(() => ask('reject', $refs.rejectButton))" @endif
         x-on:keydown.escape.window="close()">

        <x-page-header label="PERSETUJUAN" :title="$title" :subtitle="$subtitle">
            <x-slot:actions>
                <x-page-header-button variant="outline" :href="route('master.approvals.index')">Kembali ke daftar</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-6">
            @include('master.users._flash')

            {{-- 1. Status --}}
            <section aria-label="Status pengajuan" class="{{ $card }} p-5">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <p class="{{ $dt }}">Status</p>
                        <p class="mt-1 text-xl font-bold {{ $item->statusClass() }}" data-testid="approval-status">{{ $item->statusLabel() }}</p>
                        <p class="mt-1 break-words text-sm text-slate-700 dark:text-slate-300">{{ $item->summary }}</p>
                        @if ($messaging['count'] > 0)
                            <p class="mt-2 text-sm text-slate-700 dark:text-slate-300" data-testid="related-threads">
                                Ada {{ $messaging['count'] }} percakapan terkait.
                                <a href="{{ $messaging['list_url'] }}" class="rounded font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400">Lihat</a>
                            </p>
                        @endif
                    </div>
                    @unless ($item->isPending())
                        <dl class="grid min-w-0 grid-cols-1 gap-3 text-sm sm:max-w-md sm:text-right">
                            <div>
                                <dt class="{{ $dt }}">{{ $item->status === 'rejected' ? 'Ditolak oleh' : 'Disetujui oleh' }}</dt>
                                <dd class="{{ $dd }}">{{ $item->decided_by ?? '-' }} <span class="font-normal {{ $muted }}">· {{ $dateTime($item->decided_at) }}</span></dd>
                            </div>
                            @if (filled($item->note))
                                <div>
                                    <dt class="{{ $dt }}">Catatan</dt>
                                    <dd class="{{ $dd }} font-normal">{{ $item->note }}</dd>
                                </div>
                            @endif
                        </dl>
                    @endunless
                </div>
            </section>

            {{-- 2. Detail sesuai jenis --}}
            @include($handler->detailView(), ['subject' => $subject, 'item' => $item, 'detail' => $detail,
                'card' => $card, 'cardHeader' => $cardHeader, 'cardTitle' => $cardTitle, 'dl' => $dl, 'dt' => $dt, 'dd' => $dd, 'muted' => $muted,
                'date' => $date, 'dateTime' => $dateTime])

            {{-- 3. Keputusan (hanya bila menunggu) --}}
            @if ($item->isPending())
                <section aria-labelledby="decision-title" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="decision-title" class="{{ $cardTitle }}">Keputusan</h2>
                        <p class="mt-0.5 text-sm {{ $muted }}">Pengajuan yang ditolak dikembalikan ke pengaju untuk direvisi, jadi catatan penolakan wajib diisi.</p>
                    </div>
                    <div class="flex flex-col-reverse gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-end">
                        @if ($messaging['ask_url'])
                            {{-- Tombol teks: tanya pengaju (ASM) lewat Message Box; percakapan terbuka yang sama dibuka ulang. --}}
                            <a href="{{ $messaging['ask_url'] }}" data-testid="ask-asm"
                               class="inline-flex min-h-[44px] items-center justify-center rounded text-sm font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:mr-auto dark:text-blue-400 dark:hover:text-blue-300">
                                {{ $messaging['ask_existing'] ? 'Lanjutkan percakapan dengan ASM' : 'Tanyakan ke ASM' }}
                            </a>
                        @endif
                        <button type="button" x-ref="rejectButton" class="{{ $btnReject }}" x-on:click="ask('reject', $el)" x-bind:disabled="submitting"
                                x-text="submitting && mode === 'reject' ? 'Memproses...' : 'Tolak'">Tolak</button>
                        <button type="button" class="{{ $btnApprove }}" x-on:click="ask('approve', $el)" x-bind:disabled="submitting"
                                x-text="submitting && mode === 'approve' ? 'Memproses...' : 'Setujui'">Setujui</button>
                    </div>
                </section>
            @endif

            {{-- 4. Riwayat --}}
            <section aria-labelledby="history-title" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="history-title" class="{{ $cardTitle }}">Riwayat</h2>
                </div>
                @if ($logs->isEmpty())
                    <p class="px-5 py-6 text-sm {{ $muted }}">Belum ada keputusan untuk pengajuan ini.</p>
                @else
                    <ol class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($logs as $log)
                            <li class="px-5 py-3 text-sm">
                                <p>
                                    <span @class(['font-bold',
                                        'text-emerald-700 dark:text-emerald-400' => $log->action === 'approved',
                                        'text-red-700 dark:text-red-400' => $log->action === 'rejected'])>{{ $log->actionLabel() }}</span>
                                    <span class="text-slate-700 dark:text-slate-300">oleh {{ $log->actor?->name ?? 'Pengguna terhapus' }}</span>
                                    <span class="{{ $muted }}">· {{ $dateTime($log->created_at) }}</span>
                                </p>
                                @if (filled($log->note))
                                    <p class="mt-0.5 break-words {{ $muted }}">{{ $log->note }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </x-page-overlap>

        @if ($item->isPending())
            @include('master.approvals._decision-dialog')
        @endif
    </div>
</x-master-layout>
