{{-- Detail dokumen konsinyasi (ASM, milik sendiri). Isi di partial bersama consignments._document-detail (juga dipakai master). --}}
<x-asm-layout :title="'Detail '.$document->type_label" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('asm.consignments.index')],
    ['label' => 'Riwayat dokumen', 'url' => route('asm.consignments.documents')],
    ['label' => $document->number],
]" :flash="false">
    @include('consignments._document-detail', [
        'document' => $document,
        'backUrl' => route('asm.consignments.documents'),
        'backLabel' => 'Riwayat Dokumen',
        'visitDetailUrl' => $document->visit ? route('asm.visits.show', $document->visit) : null,
        'outletUrl' => $document->outlet && ! $document->outlet->trashed() ? route('asm.consignments.stock.show', $document->outlet_id) : null,
        'cancelUrl' => $cancelUrl,
    ])
</x-asm-layout>
