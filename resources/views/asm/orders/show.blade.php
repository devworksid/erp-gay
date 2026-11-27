{{-- Detail order (ASM, order milik sendiri). Isi di partial bersama orders._detail (juga dipakai master). --}}
@php
    use App\Enums\OrderStatus;

    $visit = $order->visit;
    $mine = $order->created_by === auth()->id();
@endphp

<x-asm-layout title="Detail Order" :breadcrumbs="[
    ['label' => 'Order', 'url' => route('asm.orders.index')],
    ['label' => $order->number],
]" :flash="false">
    @include('orders._detail', [
        'order' => $order,
        'backUrl' => route('asm.orders.index'),
        'backLabel' => 'Riwayat Order',
        // Take Order: kembali ke halaman Kunjungan bila kunjungan masih berjalan, selain itu ke detailnya.
        'visitUrl' => $visit ? ($visit->isRunning() && $visit->user_id === auth()->id() ? route('asm.visits.index') : route('asm.visits.show', $visit)) : null,
        'visitDetailUrl' => $visit ? route('asm.visits.show', $visit) : null,
        'cancelUrl' => $mine && $order->status === OrderStatus::MenungguVerifikasi ? route('asm.orders.cancel', $order) : null,
    ])
</x-asm-layout>
