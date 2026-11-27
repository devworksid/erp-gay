<x-asm-layout title="Tambah Rotasi" :breadcrumbs="[
    ['label' => 'Rotasi Area Sales', 'url' => route('asm.sales-rotations.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Tambah Rotasi" subtitle="Tugaskan sales ke salah satu area Anda untuk periode tertentu.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.sales-rotations.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Kartu form naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('asm.sales-rotations._form', ['mode' => 'create'])
    </x-page-overlap>
</x-asm-layout>
