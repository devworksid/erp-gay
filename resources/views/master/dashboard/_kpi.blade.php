{{--
    Kartu KPI dashboard master.
    $item: label, display (teks nilai), title (nilai lengkap untuk atribut title, opsional),
           class (warna nilai), note (keterangan), noteClass (opsional: warna keterangan),
           url (opsional: kartu bisa diklik).
--}}
@php
    $tag = $item['url'] ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($item['url']) href="{{ $item['url'] }}" @endif
    @class([
        $card,
        'block min-w-0 p-4 sm:p-5',
        'transition-colors hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:hover:border-slate-600 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-950' => $item['url'],
    ])>
    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $item['label'] }}</p>
    <p class="mt-1.5 break-words text-2xl font-bold leading-tight tracking-tight tabular-nums sm:text-[28px] {{ $item['class'] }}"
       @if ($item['title']) title="{{ $item['title'] }}" @endif>{{ $item['display'] }}</p>
    <p class="mt-1.5 break-words text-xs sm:text-sm {{ $item['noteClass'] ?? 'text-slate-500 dark:text-slate-400' }}">{{ $item['note'] }}</p>
</{{ $tag }}>
