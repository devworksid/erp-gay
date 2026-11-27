{{--
    Dialog halaman Absensi Pengguna (pola sama dengan dialog konfirmasi halaman Pengguna).
    Mobile: panel muncul dari bawah. Desktop: di tengah. Tanpa ikon, tanpa blur.
    Tutup dengan Escape (di elemen induk), klik overlay, atau tombol Tutup. Fokus dikunci (trap),
    lalu kembali ke tombol pembuka ($focusSafely).

    Butuh state Alpine di elemen induk: dialog, mode ('photos' | 'days'), photo, detail,
    close(), trap(), dan $refs.dialog.
    - photo : { name, date, in, out, inTime, outTime }   (tampilan Harian)
    - detail: { name, month, days: [{ date, status, cls, in, out }] }   (Rekap bulanan)
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogTitle = 'text-lg font-semibold text-slate-900 dark:text-slate-100';
    $dialogDesc = 'mt-1 text-sm text-slate-600 dark:text-slate-400';
    $dialogMuted = 'text-slate-500 dark:text-slate-400';
    $photo = 'mt-2 aspect-[3/4] w-full rounded-lg border border-slate-200 bg-slate-100 object-cover dark:border-slate-800 dark:bg-slate-800';
    $noPhoto = 'mt-2 rounded-lg border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400';
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="attendance-dialog-title" aria-describedby="attendance-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         x-bind:class="mode === 'photos' ? 'sm:max-w-2xl' : 'sm:max-w-md'"
         class="relative max-h-[90vh] w-full overflow-y-auto rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Foto absen masuk & pulang (Harian) --}}
        <template x-if="mode === 'photos'">
            <div>
                <h2 id="attendance-dialog-title" class="{{ $dialogTitle }}">Foto absen <span x-text="photo.name"></span></h2>
                <p id="attendance-dialog-desc" class="{{ $dialogDesc }}" x-text="photo.date"></p>
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <figure class="min-w-0">
                        <figcaption class="text-sm font-medium text-slate-700 dark:text-slate-300">Masuk <span class="tabular-nums {{ $dialogMuted }}" x-text="photo.inTime"></span></figcaption>
                        <template x-if="photo.in">
                            <img x-bind:src="photo.in" loading="lazy" x-bind:alt="'Foto absen masuk ' + photo.name + ', ' + photo.date" class="{{ $photo }}">
                        </template>
                        <template x-if="! photo.in">
                            <p class="{{ $noPhoto }}">Tidak ada foto masuk.</p>
                        </template>
                    </figure>
                    <figure class="min-w-0">
                        <figcaption class="text-sm font-medium text-slate-700 dark:text-slate-300">Pulang <span class="tabular-nums {{ $dialogMuted }}" x-text="photo.outTime"></span></figcaption>
                        <template x-if="photo.out">
                            <img x-bind:src="photo.out" loading="lazy" x-bind:alt="'Foto absen pulang ' + photo.name + ', ' + photo.date" class="{{ $photo }}">
                        </template>
                        <template x-if="! photo.out">
                            <p class="{{ $noPhoto }}">Tidak ada foto pulang.</p>
                        </template>
                    </figure>
                </div>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}">Tutup</button>
                </div>
            </div>
        </template>

        {{-- Detail per hari (Rekap bulanan) --}}
        <template x-if="mode === 'days'">
            <div>
                <h2 id="attendance-dialog-title" class="{{ $dialogTitle }} break-words" x-text="detail.name"></h2>
                <p id="attendance-dialog-desc" class="{{ $dialogDesc }}">Detail absensi <span x-text="detail.month"></span></p>
                <template x-if="detail.days.length === 0">
                    <p class="mt-4 text-sm {{ $dialogMuted }}">Belum ada tanggal yang dihitung pada bulan ini.</p>
                </template>
                <ul x-show="detail.days.length > 0"
                    class="mt-4 max-h-[55vh] divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                    <template x-for="day in detail.days" x-bind:key="day.date">
                        <li class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                            <span class="min-w-0">
                                <span class="block text-slate-900 dark:text-slate-100" x-text="day.date"></span>
                                <span class="block text-xs tabular-nums {{ $dialogMuted }}" x-text="'Masuk ' + day.in + ' – Pulang ' + day.out"></span>
                            </span>
                            <span class="shrink-0 font-bold" x-bind:class="day.cls" x-text="day.status"></span>
                        </li>
                    </template>
                </ul>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}">Tutup</button>
                </div>
            </div>
        </template>
    </div>
</div>
