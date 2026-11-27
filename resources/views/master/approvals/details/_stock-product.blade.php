{{-- Bagian bersama detail pengajuan stok: produk (link ke detail), area, pengaju. $subject = StockRequest. --}}
@php $product = $subject->product; @endphp
<div class="sm:col-span-2">
    <dt class="{{ $dt }}">Produk</dt>
    <dd class="{{ $dd }}">
        <span class="block text-xs font-normal {{ $muted }}">{{ $product?->sku ?? '-' }}</span>
        @if ($product && ! $product->trashed())
            <a href="{{ route('master.products.show', $product) }}"
               class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">{{ $product->name }}</a>
        @else
            {{ $product?->name ?? '-' }} <span class="font-normal {{ $muted }}">(dihapus)</span>
        @endif
    </dd>
</div>
<div><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $subject->area?->name ?? '-' }}</dd></div>
<div><dt class="{{ $dt }}">Diajukan oleh</dt><dd class="{{ $dd }}">{{ $subject->submitter?->name ?? '-' }}
    @if ($subject->submitter)<span class="font-normal {{ $muted }}">({{ $subject->submitter->roleLabel() }}) · {{ $dateTime($subject->created_at) }}</span>@endif</dd></div>
