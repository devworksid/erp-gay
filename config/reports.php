<?php

/*
|--------------------------------------------------------------------------
| Daftar laporan di halaman Export Laporan (master)
|--------------------------------------------------------------------------
| Dibaca resources/views/master/reports/index.blade.php untuk judul, status, dan keterangan kolom.
| Query & filter tiap laporan ada di service masing-masing:
| - orders       : App\Services\OrderReportService
| - receivables  : App\Services\ConsignmentReportService (piutang; sumber konsinyasi)
| - consignments : App\Services\ConsignmentReportService
|
| Konsinyasi & piutang hanya menghitung dokumen/pembayaran berstatus TERVALIDASI.
*/

return [
    'orders' => [
        'title' => 'Lap. Order',
        'available' => true,
        'kinds' => [
            'per_order' => 'Tanggal, nomor, area, outlet, status outlet, dibuat oleh, sumber, jumlah item, total, status, verifikasi, pembayaran.',
            'per_item' => 'Tanggal, nomor, area, outlet, SKU, produk, satuan, jumlah, harga, subtotal, status order, dibuat oleh.',
        ],
    ],

    'receivables' => [
        'title' => 'Lap. Piutang',
        'available' => true,
        // Modul Kasir belum ada: untuk saat ini piutang berasal dari konsinyasi (juga ditulis di sheet Info).
        'note' => 'Piutang saat ini berasal dari konsinyasi (lapor terjual dikurangi pembayaran, tervalidasi). Modul Kasir belum tersedia.',
        'kinds' => [
            'ringkasan' => [
                'label' => 'Ringkasan per outlet',
                'columns' => 'Area, kode & nama outlet, total tagihan, sudah dibayar, sisa piutang, pembayaran terakhir, umur piutang (hari).',
            ],
            'detail' => [
                'label' => 'Detail transaksi',
                'columns' => 'Tanggal, nomor, jenis (lapor terjual/pembayaran), area, outlet, nilai, dibuat oleh, status.',
            ],
        ],
    ],

    'consignments' => [
        'title' => 'Lap. Konsinyasi',
        'available' => true,
        'columns' => 'Tanggal, nomor, jenis (titip/lapor terjual/retur), area, outlet, SKU, produk, jumlah, harga, subtotal, kondisi (retur), status, dibuat oleh.',
    ],
];
