{{-- Detail pembayaran konsinyasi (ASM, milik sendiri). Isi di partial bersama consignments._payment-detail (juga dipakai master). --}}
<x-asm-layout title="Detail Pembayaran" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('asm.consignments.index')],
    ['label' => 'Pembayaran', 'url' => route('asm.consignments.payments.index')],
    ['label' => $payment->number],
]" :flash="false">
    @include('consignments._payment-detail', [
        'payment' => $payment,
        'summary' => $summary,
        'backUrl' => route('asm.consignments.payments.index'),
        'backLabel' => 'Riwayat Pembayaran',
        'visitDetailUrl' => $payment->visit ? route('asm.visits.show', $payment->visit) : null,
        'outletUrl' => $payment->outlet && ! $payment->outlet->trashed() ? route('asm.consignments.stock.show', $payment->outlet_id) : null,
        'cancelUrl' => $cancelUrl,
    ])
</x-asm-layout>
