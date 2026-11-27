{{-- Detail pengajuan SKU baru. $subject = App\Models\Product. --}}
@php
    /** @var \App\Models\Product $subject */
    $photo = $subject->photo_url;
@endphp

<section aria-labelledby="detail-sku" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-sku" class="{{ $cardTitle }}">Data produk</h2>
    </div>
    <div class="flex flex-col gap-4 px-5 py-4 md:flex-row">
        @if ($photo)
            <img src="{{ $photo }}" alt="Foto produk {{ $subject->name }}" loading="lazy"
                 class="h-40 w-40 shrink-0 rounded-lg border border-slate-200 object-cover dark:border-slate-800">
        @endif
        <dl class="grid min-w-0 flex-1 grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
            <div><dt class="{{ $dt }}">SKU</dt><dd class="{{ $dd }}">{{ $subject->sku }}</dd></div>
            <div><dt class="{{ $dt }}">Nama produk</dt><dd class="{{ $dd }}">{{ $subject->name }}</dd></div>
            <div><dt class="{{ $dt }}">Kategori</dt><dd class="{{ $dd }}">{{ $subject->category ?: '-' }}</dd></div>
            <div><dt class="{{ $dt }}">Satuan</dt><dd class="{{ $dd }}">{{ $subject->unit?->label() ?? '-' }}</dd></div>
            <div><dt class="{{ $dt }}">Isi per satuan</dt><dd class="{{ $dd }} tabular-nums">{{ $subject->unit_content ? number_format($subject->unit_content, 0, ',', '.').' pcs' : '-' }}</dd></div>
            <div><dt class="{{ $dt }}">Harga jual</dt><dd class="{{ $dd }} tabular-nums">{{ 'Rp'.number_format($subject->selling_price, 0, ',', '.') }}</dd></div>
            <div><dt class="{{ $dt }}">Stok minimum</dt><dd class="{{ $dd }} tabular-nums">{{ number_format($subject->min_stock, 0, ',', '.') }}</dd></div>
            <div><dt class="{{ $dt }}">Barcode</dt><dd class="{{ $dd }} tabular-nums">{{ $subject->barcode ?: '-' }}</dd></div>
            <div class="sm:col-span-2"><dt class="{{ $dt }}">Deskripsi</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $subject->description ?: '-' }}</dd></div>
        </dl>
    </div>
</section>
