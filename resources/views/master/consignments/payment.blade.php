{{-- Detail pembayaran konsinyasi (master, read-only). Isi di partial bersama consignments._payment-detail (juga dipakai ASM). --}}
<x-master-layout title="Detail Pembayaran" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => $payment->outlet?->name ?? 'Outlet', 'url' => route('master.outlets.show', $payment->outlet_id)],
    ['label' => $payment->number],
]" :flash="false">
    @include('consignments._payment-detail', [
        'payment' => $payment,
        'summary' => $summary,
        'backUrl' => $backUrl,
        'backLabel' => 'Kembali',
        'visitDetailUrl' => $payment->visit ? route('master.visits.show', $payment->visit) : null,
        'outletUrl' => route('master.outlets.show', $payment->outlet_id),
    ])
</x-master-layout>
