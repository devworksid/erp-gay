{{--
    Field periode (Periode + Dari/Sampai untuk "Pilih tanggal") bersama untuk form Export Laporan.
    Memakai state Alpine "period" dari form induk.
    Variabel: $prefix (id unik), $filters (period, dari, sampai), $periods.
--}}
@php
    $isCustom = $filters['period'] === 'custom';
@endphp
<div class="min-w-0">
    <x-input-label for="{{ $prefix }}-periode" value="Periode" />
    <x-select-input id="{{ $prefix }}-periode" name="periode" class="mt-1.5 block h-11 w-full" x-model="period">
        @foreach ($periods as $value => $label)
            <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
        @endforeach
    </x-select-input>
</div>
<div x-show="period === 'custom'" @unless ($isCustom) x-cloak @endunless class="grid min-w-0 grid-cols-2 gap-3 md:col-span-1 lg:col-span-2">
    <div class="min-w-0">
        <x-input-label for="{{ $prefix }}-dari" value="Dari" />
        <x-text-input id="{{ $prefix }}-dari" name="dari" type="date" class="mt-1.5 block h-11 w-full" :value="$filters['dari']"
                      x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" />
    </div>
    <div class="min-w-0">
        <x-input-label for="{{ $prefix }}-sampai" value="Sampai" />
        <x-text-input id="{{ $prefix }}-sampai" name="sampai" type="date" class="mt-1.5 block h-11 w-full" :value="$filters['sampai']"
                      x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" />
    </div>
</div>
