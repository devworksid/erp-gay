{{-- Detail pengajuan input stok. $subject = StockRequest (input), $detail: current, after. --}}
@php
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $unit = mb_strtolower($subject->product?->unit?->label() ?? 'pcs');
@endphp

<section aria-labelledby="detail-stock-input" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-stock-input" class="{{ $cardTitle }}">Detail input stok</h2>
    </div>
    <dl class="{{ $dl }}">
        @include('master.approvals.details._stock-product')
        <div><dt class="{{ $dt }}">Jumlah diajukan</dt><dd class="{{ $dd }} tabular-nums text-emerald-700 dark:text-emerald-400">+{{ $num($subject->quantity) }} {{ $unit }}</dd></div>
        <div><dt class="{{ $dt }}">Stok saat diajukan</dt><dd class="{{ $dd }} tabular-nums">{{ $num($subject->stock_at_request) }}</dd></div>
        <div><dt class="{{ $dt }}">Stok saat ini</dt><dd class="{{ $dd }} tabular-nums" data-testid="stock-current">{{ $num($detail['current']) }}</dd></div>
        <div>
            <dt class="{{ $dt }}">{{ $subject->isPending() ? 'Stok setelah disetujui' : 'Stok bila ditambahkan sekarang' }}</dt>
            <dd class="{{ $dd }} tabular-nums" data-testid="stock-after">{{ $num($detail['after']) }}</dd>
        </div>
        @include('master.approvals.details._stock-reason')
    </dl>
</section>
