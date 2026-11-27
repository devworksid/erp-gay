{{--
    Dialog konfirmasi (Alpine) untuk halaman daftar & detail outlet.
    Markup & gaya sama persis dengan dialog halaman Pengguna (master.users._confirm-dialog);
    hanya teksnya yang khusus outlet.

    Butuh state Alpine di elemen induk: dialog, mode ('status' | 'delete'), target, submitting,
    close(), trap(), dan $refs.dialog (tombol Batal ditandai data-dialog-cancel).
    target: { name, code, statusUrl, deleteUrl, active, pointUrl?, point? }
    Mode 'point' (detail outlet): "Pakai titik ini" dari kunjungan terakhir.
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogDanger = 'bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';
    $dialogPrimary = 'bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500';
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Ubah status aktif --}}
        <template x-if="mode === 'status'">
            <div>
                <h2 id="confirm-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100"
                    x-text="target.active ? 'Nonaktifkan outlet' : 'Aktifkan outlet'"></h2>
                <p id="confirm-dialog-desc" class="mt-2 text-sm text-slate-600 dark:text-slate-400"
                   x-text="target.active
                       ? `${target.name} (${target.code}) tidak akan muncul di pilihan kunjungan dan order sampai diaktifkan kembali.`
                       : `${target.name} (${target.code}) akan muncul lagi di pilihan kunjungan dan order.`"></p>

                <form method="POST" x-bind:action="target.statusUrl" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('PATCH')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" x-bind:disabled="submitting"
                            x-bind:class="target.active ? @js($dialogDanger) : @js($dialogPrimary)"
                            class="{{ $dialogBtn }}"
                            x-text="submitting ? 'Memproses...' : (target.active ? 'Ya, nonaktifkan' : 'Ya, aktifkan')"></button>
                </form>
            </div>
        </template>

        {{-- Pakai titik check-in kunjungan terakhir sebagai titik outlet --}}
        <template x-if="mode === 'point'">
            <div>
                <h2 id="confirm-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Pakai titik ini?</h2>
                <p id="confirm-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Titik lokasi <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="`${target.name} (${target.code})`"></span>
                    akan diisi dengan titik check-in kunjungan terakhir:
                    <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="target.point"></span>.
                    Titik bisa dipindahkan lagi lewat Tagging Map.
                </p>

                <form method="POST" x-bind:action="target.pointUrl" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('PATCH')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" x-bind:disabled="submitting" class="{{ $dialogBtn }} {{ $dialogPrimary }}"
                            x-text="submitting ? 'Menyimpan...' : 'Ya, pakai titik ini'"></button>
                </form>
            </div>
        </template>

        {{-- Hapus (soft delete) --}}
        <template x-if="mode === 'delete'">
            <div>
                <h2 id="confirm-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Hapus outlet</h2>
                <p id="confirm-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Hapus outlet <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="`${target.name} (${target.code})`"></span>?
                    Outlet tidak akan muncul lagi di daftar. Riwayat datanya tetap tersimpan dan kodenya tidak dipakai ulang.
                </p>

                <form method="POST" x-bind:action="target.deleteUrl" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('DELETE')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" x-bind:disabled="submitting"
                            class="{{ $dialogBtn }} {{ $dialogDanger }}"
                            x-text="submitting ? 'Menghapus...' : 'Ya, hapus'"></button>
                </form>
            </div>
        </template>
    </div>
</div>
