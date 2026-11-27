<x-master-layout title="Tambah Outlet" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header label="WILAYAH" title="Tambah Outlet" subtitle="Daftarkan toko pelanggan baru beserta lokasinya.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.outlets.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Alert + form: kartu pertama ("Data outlet") naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('master.outlets._form', ['mode' => 'create'])
    </x-page-overlap>
</x-master-layout>
