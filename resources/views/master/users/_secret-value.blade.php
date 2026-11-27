{{--
    Nilai sensitif (NIK / rekening) yang tampil tersamar, dengan tombol teks "Tampilkan".
    Variabel: $secret = ['masked' => ?string, 'full' => ?string], $label (untuk aria-label).
    'full' hanya diisi untuk role master; tanpa itu tombol tidak dirender.
--}}
@if (blank($secret['masked']))
    -
@else
    <span x-data="{ shown: false }" class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
        <span class="font-mono tabular-nums" x-show="! shown">{{ $secret['masked'] }}</span>
        @if (filled($secret['full']))
            <span class="font-mono tabular-nums" x-show="shown" x-cloak>{{ $secret['full'] }}</span>
            <button type="button" x-on:click="shown = ! shown"
                    x-bind:aria-label="shown ? 'Sembunyikan {{ $label }}' : 'Tampilkan {{ $label }}'"
                    class="inline-flex min-h-[44px] items-center rounded text-xs font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500"
                    x-text="shown ? 'Sembunyikan' : 'Tampilkan'">Tampilkan</button>
        @endif
    </span>
@endif
