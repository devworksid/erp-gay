<x-asm-layout title="Ubah Rotasi" :breadcrumbs="[
    ['label' => 'Rotasi Area Sales', 'url' => route('asm.sales-rotations.index')],
    ['label' => 'Ubah'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Ubah Rotasi"
                   :subtitle="$rotation->sales?->name.' · '.$rotation->area?->name.' · '.$rotation->status_label">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.sales-rotations.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Kartu form naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('asm.sales-rotations._form', ['mode' => 'edit'])
    </x-page-overlap>
</x-asm-layout>
