{{-- Detail order (master, read-only). Isi di partial bersama orders._detail (juga dipakai ASM). --}}
<x-master-layout title="Detail Order" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('master.outlets.index')],
    ['label' => $order->outlet?->name ?? 'Outlet', 'url' => route('master.outlets.show', $order->outlet_id)],
    ['label' => $order->number],
]" :flash="false">
    @include('orders._detail', [
        'order' => $order,
        'backUrl' => $backUrl,
        'backLabel' => 'Kembali',
        'visitDetailUrl' => $order->visit ? route('master.visits.show', $order->visit) : null,
        'outletUrl' => route('master.outlets.show', $order->outlet_id),
    ])
</x-master-layout>
