<x-master-layout title="Tambah Rotasi" :breadcrumbs="[
    ['label' => 'Rotasi Area ASM', 'url' => route('master.asm-rotations.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Tambah Rotasi" subtitle="Tugaskan ASM ke sebuah area untuk periode tertentu.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.asm-rotations.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Kartu form naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('master.asm-rotations._form', ['mode' => 'create'])
    </x-page-overlap>
</x-master-layout>
