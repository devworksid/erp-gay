{{--
    Peta Google Maps (iframe) untuk satu titik koordinat.
    Dipakai di detail outlet; bisa dipakai ulang (Tagging Map, detail kunjungan, dll.).

    - services.google_maps.embed_key (GOOGLE_MAPS_EMBED_KEY) terisi -> Maps Embed API resmi:
      https://www.google.com/maps/embed/v1/place?key=KEY&q=LAT,LNG&zoom=17
    - Kosong -> https://maps.google.com/maps?q=LAT,LNG&z=17&output=embed
    - Koordinat tidak valid/kosong -> tidak merender apa pun (tampilkan placeholder di pemanggil).

    Props: lat, lng, label (untuk title iframe), zoom (default 17).
    Tinggi default 240px (mobile) / 320px (lg); bisa ditimpa lewat class.

    Contoh: <x-google-map-embed :lat="$outlet->latitude" :lng="$outlet->longitude" :label="$outlet->name" />
--}}
@props([
    'lat' => null,
    'lng' => null,
    'label' => null,
    'zoom' => 17,
])

@php
    // Hanya angka valid dalam rentang koordinat; diformat ulang (maks. 7 desimal) supaya
    // tidak ada karakter lain yang ikut masuk ke URL.
    $format = function ($value, float $max) {
        if (! is_numeric($value) || abs((float) $value) > $max) {
            return null;
        }
        $text = rtrim(rtrim(number_format((float) $value, 7, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    };
    $latText = $format($lat, 90);
    $lngText = $format($lng, 180);
    $zoom = max(1, min(21, (int) $zoom));

    $src = null;
    if ($latText !== null && $lngText !== null) {
        $q = rawurlencode($latText.','.$lngText);
        $key = (string) config('services.google_maps.embed_key');

        $src = $key !== ''
            ? 'https://www.google.com/maps/embed/v1/place?key='.rawurlencode($key).'&q='.$q.'&zoom='.$zoom
            : 'https://maps.google.com/maps?q='.$q.'&z='.$zoom.'&output=embed';
    }

    $title = 'Peta lokasi'.(filled($label) ? ' '.$label : '');
@endphp

@if ($src)
    <iframe src="{{ $src }}" title="{{ $title }}"
            loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen
            {{ $attributes->merge(['class' => 'block h-60 w-full rounded-lg border border-slate-200 lg:h-80 dark:border-slate-800']) }}></iframe>
@endif
