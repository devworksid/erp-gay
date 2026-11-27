{{--
    Header band halaman master (dipakai halaman daftar, tambah, ubah, dan detail Pengguna).
    Latar solid, melebar penuh mengisi area konten: margin negatif menyamai padding <main>
    di layouts.master (px-4 py-6 / sm:px-6 / lg:px-8 lg:py-8).

    Padding bawah selalu besar supaya kartu pertama bisa naik menimpa band lewat
    <x-page-overlap>. Ukurannya sama di semua halaman.

    Props (atau slot bernama dengan nama sama): label, title, subtitle.
    Slot:
    - actions : tombol di kanan (mobile: full width, bertumpuk di bawah judul).
                Pakai <x-page-header-button> supaya gayanya seragam.
    - $slot   : isi tambahan di bawah subjudul (mis. badge role/status).

    Contoh:
        <x-page-header title="Pengguna" subtitle="Kelola akun ...">
            <x-slot:actions>
                <x-page-header-button :href="route('...')">Tambah Pengguna</x-page-header-button>
            </x-slot:actions>
        </x-page-header>
        <x-page-overlap class="space-y-6"> ...kartu... </x-page-overlap>
--}}
@props([
    'label' => 'MANAJEMEN',
    'title' => '',
    'subtitle' => null,
])

<div class="-mx-4 -mt-6 border-b border-blue-900 bg-blue-900 px-4 pb-24 pt-6 sm:-mx-6 sm:px-6 sm:pb-28 lg:-mx-8 lg:-mt-8 lg:px-8 lg:pt-8 dark:border-slate-800 dark:bg-slate-900">
    <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wider text-blue-200 dark:text-slate-400">{{ $label }}</p>
            <h1 class="mt-1 break-words text-2xl font-bold tracking-tight text-white sm:text-3xl">{{ $title }}</h1>
            @if (filled((string) $subtitle))
                <p class="mt-1 break-words text-sm text-blue-100 dark:text-slate-400">{{ $subtitle }}</p>
            @endif
            {{ $slot }}
        </div>

        @isset($actions)
            <div class="flex w-full shrink-0 flex-col gap-3 sm:w-auto sm:flex-row sm:items-center">
                {{ $actions }}
            </div>
        @endisset
    </div>
</div>
