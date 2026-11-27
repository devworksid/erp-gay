{{--
    Tanda aplikasi 32x32: logo (pengaturan app_logo_path) atau, bila tidak ada logo,
    inisial otomatis dari nama aplikasi di kotak biru tua (SettingService::appInitials()).
    Dipakai di sidebar master dan halaman login. Dekoratif (aria-hidden): nama aplikasi
    selalu ditulis di sebelahnya.
--}}
@php
    $brand = $appBrand ?? app(\App\Services\SettingService::class)->brand();
@endphp

@if ($brand['logo_url'])
    <img src="{{ $brand['logo_url'] }}" alt="" width="32" height="32" aria-hidden="true"
         {{ $attributes->merge(['class' => 'h-8 w-8 shrink-0 rounded-md object-contain']) }}>
@else
    <span aria-hidden="true"
          {{ $attributes->merge(['class' => 'flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-blue-800 text-[13px] font-bold text-white dark:bg-blue-600']) }}>{{ $brand['initials'] }}</span>
@endif
