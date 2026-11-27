{{-- Dashboard ASM: isi sama dengan dashboard master (dashboard/_panel), dibatasi area milik ASM. --}}
<x-asm-layout title="Dashboard" :flash="false">
@include('dashboard._panel', ['dashboard' => [
    'route' => 'asm.dashboard',
    'subtitle' => 'Pantau kinerja area Anda.',
    'allAreasLabel' => 'Semua area saya',
    'links' => false, // halaman ASM terkait belum ada
    'consignmentUrl' => route('asm.consignments.index'),
    // Alert tampil di bawah grup Operasional (lihat slot di dashboard/_panel).
    'noticeTitle' => $hasAreas ? null : 'Belum ada area',
    'notice' => $hasAreas ? null : 'Anda belum ditugaskan ke area mana pun. Hubungi Master untuk diatur lewat Rotasi Area ASM.',
]])
</x-asm-layout>
