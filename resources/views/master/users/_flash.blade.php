{{--
    Pesan flash halaman Pengguna (dipakai bersama header band; layout memakai :flash="false").
    Tanpa ikon, bisa ditutup.
--}}
@if (session('success'))
    <div x-data="{ show: true }" x-show="show" role="status"
         class="flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 shadow-sm dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300">
        <p class="min-w-0 pt-0.5">{{ session('success') }}</p>
        <button type="button" x-on:click="show = false"
                class="-my-1 inline-flex min-h-[44px] shrink-0 items-center rounded px-2 font-medium text-emerald-800 hover:bg-emerald-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 sm:min-h-0 sm:py-1 dark:text-emerald-300 dark:hover:bg-emerald-900 dark:focus-visible:ring-emerald-400">
            Tutup
        </button>
    </div>
@endif

@if (session('error'))
    <div x-data="{ show: true }" x-show="show" role="alert"
         class="flex items-start justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
        <p class="min-w-0 pt-0.5">{{ session('error') }}</p>
        <button type="button" x-on:click="show = false"
                class="-my-1 inline-flex min-h-[44px] shrink-0 items-center rounded px-2 font-medium text-red-800 hover:bg-red-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 sm:min-h-0 sm:py-1 dark:text-red-300 dark:hover:bg-red-900 dark:focus-visible:ring-red-400">
            Tutup
        </button>
    </div>
@endif
