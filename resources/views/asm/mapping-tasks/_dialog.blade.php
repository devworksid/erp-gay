{{--
    Dialog konfirmasi Mapping Task (Alpine): "Batalkan" (wajib alasan) dan "Hapus".
    Sama dengan dialog Rotasi Area Sales: mobile panel dari bawah, desktop di tengah.
    State induk: dialog, mode ('cancel' | 'delete'), target {outlet, sales, date, cancelUrl, deleteUrl},
    reason, submitting, close(), trap(), $refs.dialog.
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogDanger = $dialogBtn.' bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $strong = 'font-semibold text-slate-900 dark:text-slate-100';
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="task-dialog-title" aria-describedby="task-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Batalkan task --}}
        <template x-if="mode === 'cancel'">
            <form method="POST" x-bind:action="target.cancelUrl" x-on:submit="submitting = true">
                @csrf
                @method('PATCH')
                <h2 id="task-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Batalkan task</h2>
                <p id="task-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Batalkan kunjungan <span class="{{ $strong }}" x-text="target.sales"></span>
                    ke <span class="{{ $strong }}" x-text="target.outlet"></span>
                    pada <span x-text="target.date"></span>? Task tetap tercatat dengan status Dibatalkan.
                </p>

                <div class="mt-4">
                    <x-input-label for="task-cancel-reason" value="Alasan pembatalan" />
                    <textarea id="task-cancel-reason" name="cancelled_reason" rows="3" maxlength="255" required data-dialog-autofocus
                              x-model="reason" class="{{ $textarea }}" placeholder="Mis. toko tutup, sales sakit"></textarea>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Wajib diisi, maksimal 255 karakter.</p>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Kembali</button>
                    <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting || ! reason.trim()"
                            x-text="submitting ? 'Memproses...' : 'Ya, batalkan'"></button>
                </div>
            </form>
        </template>

        {{-- Hapus task (besok dan seterusnya) --}}
        <template x-if="mode === 'delete'">
            <form method="POST" x-bind:action="target.deleteUrl" x-on:submit="submitting = true">
                @csrf
                @method('DELETE')
                <h2 id="task-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Hapus task</h2>
                <p id="task-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Hapus kunjungan <span class="{{ $strong }}" x-text="target.sales"></span>
                    ke <span class="{{ $strong }}" x-text="target.outlet"></span>
                    pada <span x-text="target.date"></span>? Task akan dihapus permanen.
                </p>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting"
                            x-text="submitting ? 'Menghapus...' : 'Ya, hapus'"></button>
                </div>
            </form>
        </template>
    </div>
</div>
