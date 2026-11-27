{{--
    Pemilih titik lokasi (peta Leaflet + input latitude/longitude). Logika di
    resources/js/maps/location-picker.js (Alpine.data('locationPicker')).

    - Klik peta menaruh/memindahkan marker (bisa digeser); input ikut terisi.
    - Mengetik koordinat memindahkan marker.
    - "Gunakan lokasi saya" (Geolocation API) dan "Hapus titik".
    - Tanpa JavaScript: input latitude/longitude tetap bisa diisi manual.

    Props: name-lat (default "latitude"), name-lng (default "longitude"), lat, lng.
    Pesan validasi diambil dari $errors untuk kedua nama field.

    Contoh: <x-location-picker name-lat="latitude" name-lng="longitude"
                               :lat="old('latitude', $outlet->latitude)" :lng="old('longitude', $outlet->longitude)" />
--}}
@props([
    'nameLat' => 'latitude',
    'nameLng' => 'longitude',
    'lat' => null,
    'lng' => null,
])

@php
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $optional = 'font-normal text-slate-500 dark:text-slate-400';
    $textBtn = 'inline-flex min-h-[44px] items-center rounded text-sm font-semibold focus:outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-60 lg:min-h-0';
    $config = ['lat' => $lat === null ? null : (string) $lat, 'lng' => $lng === null ? null : (string) $lng];
@endphp

<div {{ $attributes->merge(['class' => 'min-w-0']) }} x-data="locationPicker(@js($config))">
    {{-- Peta: 240px di mobile, 320px mulai lg --}}
    <div class="relative">
        <div x-ref="map" role="application" aria-label="Peta pemilih lokasi. Klik peta untuk menaruh titik."
             class="h-60 w-full overflow-hidden rounded-lg border border-slate-200 lg:h-80 dark:border-slate-800"></div>
        <p x-cloak x-show="mapError" x-text="mapError" role="alert"
           class="absolute inset-0 flex items-center justify-center rounded-lg bg-slate-50 px-6 text-center text-sm text-slate-600 dark:bg-slate-900 dark:text-slate-400"></p>
    </div>
    <p class="{{ $hint }}">Klik peta untuk menaruh titik, lalu geser titik untuk merapikan posisinya.</p>

    <div class="mt-4 grid grid-cols-1 gap-x-5 gap-y-5 md:grid-cols-2">
        <div class="min-w-0">
            <x-input-label :for="$nameLat">Latitude <span class="{{ $optional }}">(opsional)</span></x-input-label>
            <x-text-input :id="$nameLat" :name="$nameLat" type="text" inputmode="decimal" class="mt-1.5 block w-full"
                          :value="$lat" x-model="lat" placeholder="-7.4722" autocomplete="off" />
            <x-input-error :messages="$errors->get($nameLat)" class="mt-1.5" />
        </div>
        <div class="min-w-0">
            <x-input-label :for="$nameLng">Longitude <span class="{{ $optional }}">(opsional)</span></x-input-label>
            <x-text-input :id="$nameLng" :name="$nameLng" type="text" inputmode="decimal" class="mt-1.5 block w-full"
                          :value="$lng" x-model="lng" placeholder="112.4338" autocomplete="off" />
            <x-input-error :messages="$errors->get($nameLng)" class="mt-1.5" />
        </div>
    </div>

    <div class="mt-2 flex flex-wrap items-center gap-x-6">
        <button type="button" x-on:click="useMyLocation()" x-bind:disabled="locating"
                class="{{ $textBtn }} text-blue-700 hover:text-blue-900 hover:underline focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">
            <span x-text="locating ? 'Mencari lokasi...' : 'Gunakan lokasi saya'">Gunakan lokasi saya</span>
        </button>
        <button type="button" x-show="lat !== '' || lng !== ''" x-on:click="clearPoint()"
                class="{{ $textBtn }} text-red-700 hover:text-red-800 hover:underline focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400">
            Hapus titik
        </button>
    </div>
    <p x-cloak x-show="geoError" x-text="geoError" role="alert" class="mt-1.5 text-sm text-red-700 dark:text-red-400"></p>
</div>
