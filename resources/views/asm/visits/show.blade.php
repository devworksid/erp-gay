{{-- Detail kunjungan (ASM). Isi di partial bersama visits._detail (juga dipakai master). --}}
<x-asm-layout title="Detail Kunjungan" :breadcrumbs="[
    ['label' => 'Kunjungan', 'url' => route('asm.visits.index')],
    ['label' => 'Detail'],
]" :flash="false">
    @include('visits._detail', [
        'visit' => $visit,
        'backUrl' => route('asm.visits.index'),
        'reportUrl' => $visit->isRunning() && $visit->user_id === auth()->id() ? route('asm.visits.report', $visit) : null,
    ])
</x-asm-layout>
