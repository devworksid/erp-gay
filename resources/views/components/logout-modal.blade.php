{{--
    Konfirmasi keluar (logout) untuk semua panel. Dipasang SEKALI di layouts/panel.blade.php
    (dipakai layout master & ASM).
    Pola sama dengan dialog halaman lain: overlay, Escape, fokus terkunci (trap), panel dari bawah di
    mobile & di tengah di desktop (maks. 420px), fokus aman lewat $focusSafely.

    Buka dari mana saja:
        $dispatch('open-logout-modal', { trigger: $el })                       // fokus kembali ke $el
        $dispatch('open-logout-modal', { trigger: $el, fallback: otherEl })    // bila $el tersembunyi
    Proses logout tidak berubah: form POST ke route('logout') dengan @csrf di dalam modal.
    z-50: di atas bottom nav (z-30) dan sheet (z-40).
--}}
@php
    $appName = setting('app_name', config('app.name'));
    $btn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = $btn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $btnDanger = $btn.' bg-red-600 text-white hover:bg-red-700 focus-visible:ring-red-600 dark:bg-red-500 dark:hover:bg-red-600 dark:focus-visible:ring-red-400';
@endphp

<div x-data="{
        open: false,
        submitting: false,
        trigger: null,
        fallback: null,
        show(detail) {
            this.trigger = detail?.trigger ?? document.activeElement;
            this.fallback = detail?.fallback ?? null;
            this.submitting = false;
            this.open = true;
            document.documentElement.classList.add('overflow-hidden');
            {{-- Fokus awal di Batal, supaya Enter tidak langsung logout. --}}
            this.$focusSafely(() => this.$refs.cancel, { fallback: () => this.$refs.panel });
        },
        close() {
            if (! this.open || this.submitting) return;
            this.open = false;
            document.documentElement.classList.remove('overflow-hidden');
            const trigger = this.trigger, fallback = this.fallback;
            this.trigger = this.fallback = null;
            {{-- Kembali ke tombol Keluar yang diklik; bila sudah tersembunyi (mis. di sheet yang ditutup), ke fallback. --}}
            const visible = (el) => !! el && el.isConnected && el.getClientRects().length > 0;
            this.$focusSafely(() => (visible(trigger) ? trigger : fallback));
        },
        trap(e) {
            if (! this.$refs.panel) return;
            const items = [...this.$refs.panel.querySelectorAll('button:not([disabled]), [href], input:not([type=hidden]), [tabindex]:not([tabindex=\'-1\'])')]
                .filter(el => el.offsetParent !== null);
            if (! items.length) { e.preventDefault(); return; }
            const first = items[0], last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        },
     }"
     x-on:open-logout-modal.window="show($event.detail)"
     x-on:keydown.escape.window="close()"
     data-testid="logout-modal">
    <div x-cloak x-show="open" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
        <div x-show="open" x-on:click="close()" aria-hidden="true"
             x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             class="absolute inset-0 bg-slate-900/60"></div>

        <div x-ref="panel" x-show="open" role="dialog" tabindex="-1" aria-modal="true"
             aria-labelledby="logout-modal-title" aria-describedby="logout-modal-desc"
             x-on:keydown.tab="trap($event)"
             x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
             x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
             class="relative w-full rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm focus:outline-none sm:max-w-[420px] sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
            <h2 id="logout-modal-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Keluar dari aplikasi?</h2>
            <p id="logout-modal-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                Anda perlu login kembali untuk mengakses {{ $appName }}.
            </p>

            <form method="POST" action="{{ route('logout') }}" x-on:submit="submitting = true"
                  class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                @csrf
                <button type="button" x-ref="cancel" data-dialog-cancel x-on:click="close()" class="{{ $btnOutline }}" x-bind:disabled="submitting">Batal</button>
                <button type="submit" class="{{ $btnDanger }}" x-bind:disabled="submitting"
                        x-text="submitting ? 'Keluar...' : 'Ya, keluar'">Ya, keluar</button>
            </form>
        </div>
    </div>
</div>
