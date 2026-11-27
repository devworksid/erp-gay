@props(['loadingText' => null])

{{--
    Jika `loading-text` diisi, tombol akan disabled dan menampilkan teks tersebut
    selama variabel Alpine `loading` bernilai true. Form induk harus punya:
    x-data="{ loading: false }" x-on:submit="loading = true"
--}}
<button
    {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex min-h-[44px] items-center justify-center rounded-md border border-transparent bg-blue-800 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors duration-150 hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2 active:bg-blue-950 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-blue-500 dark:text-slate-950 dark:hover:bg-blue-400 dark:focus:ring-blue-500 dark:focus:ring-offset-slate-900 dark:active:bg-blue-600']) }}
    @if ($loadingText) x-bind:disabled="loading" @endif
>
    @if ($loadingText)
        <span x-show="!loading">{{ $slot }}</span>
        <span x-show="loading" x-cloak>{{ $loadingText }}</span>
    @else
        {{ $slot }}
    @endif
</button>
