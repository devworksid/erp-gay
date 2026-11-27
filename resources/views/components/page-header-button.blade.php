{{--
    Tombol di dalam <x-page-header> (di atas latar blue-900; dark: slate-900).
    - variant="primary" : latar putih, teks blue-900 (dark: blue-600, teks putih)
    - variant="outline" : border putih/40, teks putih
    Tinggi 44px; mobile full width (ditumpuk oleh slot actions).
    Dengan href -> <a>, tanpa href -> <button type="button">.
--}}
@props([
    'variant' => 'primary',
    'href' => null,
])

@php
    $classes = 'inline-flex h-11 w-full items-center justify-center whitespace-nowrap rounded-lg px-5 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-blue-900 sm:w-auto dark:focus-visible:ring-blue-400 dark:focus-visible:ring-offset-slate-900 '
        .($variant === 'outline'
            ? 'border border-white/40 text-white hover:bg-white/10 dark:border-slate-700 dark:hover:bg-slate-800'
            : 'bg-white text-blue-900 hover:bg-blue-50 dark:bg-blue-600 dark:text-white dark:hover:bg-blue-500');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="button" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
