{{-- Bagian bersama: alasan & lampiran pengajuan stok. $subject = StockRequest. --}}
<div class="sm:col-span-2"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $subject->reason }}</dd></div>
<div>
    <dt class="{{ $dt }}">Lampiran</dt>
    <dd class="{{ $dd }}">
        @if ($subject->attachment_url)
            <a href="{{ $subject->attachment_url }}" target="_blank" rel="noopener"
               class="rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300">Lihat lampiran</a>
        @else
            <span class="font-normal {{ $muted }}">Tidak ada</span>
        @endif
    </dd>
</div>
