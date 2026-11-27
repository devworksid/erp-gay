{{-- Detail dokumen konsinyasi (master, read-only). Isi di partial bersama consignments._document-detail (juga dipakai ASM). --}}
<x-master-layout :title="'Detail '.$document->type_label" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => $document->outlet?->name ?? 'Outlet', 'url' => route('master.outlets.show', $document->outlet_id)],
    ['label' => $document->number],
]" :flash="false">
    @include('consignments._document-detail', [
        'document' => $document,
        'backUrl' => $backUrl,
        'backLabel' => 'Kembali',
        'visitDetailUrl' => $document->visit ? route('master.visits.show', $document->visit) : null,
        'outletUrl' => route('master.outlets.show', $document->outlet_id),
    ])
</x-master-layout>
