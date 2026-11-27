<x-master-layout title="Ubah Outlet" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => 'Ubah'],
]" :flash="false">
    <x-page-header label="WILAYAH" title="Ubah Outlet" :subtitle="$outlet->code.' · '.$outlet->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.outlets.index')">Kembali ke daftar</x-page-header-button>
            <x-page-header-button variant="outline" :href="route('master.outlets.show', $outlet)">Lihat detail</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Alert + form: kartu pertama naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('master.outlets._form', ['mode' => 'edit'])
    </x-page-overlap>
</x-master-layout>
