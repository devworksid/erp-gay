<x-asm-layout title="Tambah Sales" :breadcrumbs="[
    ['label' => 'Akun Sales', 'url' => route('asm.sales-accounts.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Tambah Sales" subtitle="Ajukan akun sales baru. Akun bisa dipakai login setelah disetujui Master.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.sales-accounts.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Alert + form: kartu pertama ("Akun login") naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('asm.sales-accounts._form', ['mode' => 'create'])
    </x-page-overlap>
</x-asm-layout>
