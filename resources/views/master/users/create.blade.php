<x-master-layout title="Tambah Pengguna" :breadcrumbs="[
    ['label' => 'Pengguna', 'url' => route('master.users.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header title="Tambah Pengguna" subtitle="Buat akun baru untuk Area Sales Manager atau Logistik.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.users.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Alert + form: kartu pertama ("Akun login") naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('master.users._form', ['mode' => 'create'])
    </x-page-overlap>
</x-master-layout>
