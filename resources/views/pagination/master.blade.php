{{--
    Paginasi halaman master (bahasa Indonesia). Pakai: $paginator->links('pagination.master')
    Mobile: Sebelumnya / Halaman x dari y / Berikutnya. Desktop: + nomor halaman.
--}}
@php
    $base = 'inline-flex h-11 min-w-[44px] items-center justify-center rounded-md border px-3 text-sm font-medium lg:h-9 lg:min-w-[36px]';
    $link = $base.' border-slate-200 bg-white text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $disabled = $base.' cursor-not-allowed border-slate-200 bg-white text-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-500';
    $current = $base.' border-blue-800 bg-blue-800 text-white dark:border-blue-600 dark:bg-blue-600';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-between gap-3">
        {{-- Sebelumnya --}}
        @if ($paginator->onFirstPage())
            <span class="{{ $disabled }}" aria-disabled="true">Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }}">Sebelumnya</a>
        @endif

        {{-- Mobile: posisi halaman --}}
        <p class="text-sm text-slate-600 sm:hidden dark:text-slate-400">
            Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}
        </p>

        {{-- Desktop & tablet: nomor halaman --}}
        <ul class="hidden items-center gap-1 sm:flex">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="px-2 text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="{{ $current }}" aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $link }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
        </ul>

        {{-- Berikutnya --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }}">Berikutnya</a>
        @else
            <span class="{{ $disabled }}" aria-disabled="true">Berikutnya</span>
        @endif
    </nav>
@endif
