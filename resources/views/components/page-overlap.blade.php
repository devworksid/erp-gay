{{--
    Area konten yang naik menimpa <x-page-header>. Margin atas negatif dan z-index sama
    di semua halaman, jadi jarak tumpang tindihnya selalu seragam (band pb-24/sm:pb-28,
    overlap -mt-16/sm:-mt-20 -> sisa band 32px di bawah judul/tombol).

    Isi: alert flash (opsional) lalu kartu-kartu. Kartu di dalamnya harus berlatar solid
    (putih; dark: slate-900) dan ber-border supaya tidak transparan di atas band.
    Atur jarak antar-isi lewat class, mis. class="space-y-6".
--}}
<div {{ $attributes->merge(['class' => 'relative z-10 -mt-16 sm:-mt-20']) }}>
    {{ $slot }}
</div>
