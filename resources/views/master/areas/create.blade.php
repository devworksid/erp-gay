<x-master-layout title="Tambah Area" :breadcrumbs="[
    ['label' => 'Area', 'url' => route('master.areas.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header title="Tambah Area" subtitle="Buat wilayah kerja baru.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.areas.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Kartu form naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('master.areas._form', ['mode' => 'create'])
    </x-page-overlap>
</x-master-layout>
