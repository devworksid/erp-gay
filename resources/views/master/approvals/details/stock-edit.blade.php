{{-- Detail pengajuan edit stok. $subject = StockRequest (edit), $detail: current, diff, changed. --}}
@php
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $diff = $detail['diff'];
    $diffText = $diff === 0 ? '0' : ($diff > 0 ? '+' : '−').$num(abs($diff));
    $diffClass = $diff > 0 ? 'text-emerald-700 dark:text-emerald-400' : ($diff < 0 ? 'text-red-700 dark:text-red-400' : '');
@endphp

@if ($subject->isPending() && $detail['changed'])
    <p role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300" data-testid="stock-drift">
        Stok berubah sejak diajukan (dari {{ $num($subject->stock_at_request) }} menjadi {{ $num($detail['current']) }}). Jika disetujui, stok akan menjadi {{ $num($subject->quantity) }}.
    </p>
@endif

<section aria-labelledby="detail-stock-edit" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-stock-edit" class="{{ $cardTitle }}">Detail edit stok</h2>
    </div>
    <dl class="{{ $dl }}">
        @include('master.approvals.details._stock-product')
        <div><dt class="{{ $dt }}">Stok saat diajukan</dt><dd class="{{ $dd }} tabular-nums">{{ $num($subject->stock_at_request) }}</dd></div>
        <div><dt class="{{ $dt }}">Stok saat ini</dt><dd class="{{ $dd }} tabular-nums" data-testid="stock-current">{{ $num($detail['current']) }}</dd></div>
        <div><dt class="{{ $dt }}">Stok baru diajukan</dt><dd class="{{ $dd }} tabular-nums">{{ $num($subject->quantity) }}</dd></div>
        @if ($subject->isPending())
            <div>
                <dt class="{{ $dt }}">Selisih yang akan diterapkan</dt>
                <dd class="{{ $dd }} tabular-nums {{ $diffClass }}" data-testid="stock-diff">{{ $diffText }}</dd>
            </div>
        @endif
        @include('master.approvals.details._stock-reason')
    </dl>
</section>
