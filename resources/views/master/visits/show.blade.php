{{-- Detail kunjungan (master, read-only). Isi di partial bersama visits._detail (juga dipakai ASM). --}}
<x-master-layout title="Detail Kunjungan" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => 'Detail Kunjungan'],
]" :flash="false">
    @include('visits._detail', ['visit' => $visit, 'backUrl' => $backUrl])
</x-master-layout>
