<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * 18 produk contoh (barang konsumsi generik, tanpa merek asli): 15 disetujui + aktif,
 * 2 menunggu approval, 1 ditolak. Stok tiap area diisi lewat StockService (stok_masuk);
 * beberapa produk menipis dan 2 habis di area tertentu (stok_masuk lalu penyesuaian ke 0).
 *
 * Tidak dipanggil DatabaseSeeder. Jalankan manual:
 *   php artisan db:seed --class=ProductSeeder
 * Aman dijalankan ulang: produk dicari berdasarkan nama; stok hanya diisi bila belum ada mutasi.
 */
class ProductSeeder extends Seeder
{
    public function run(StockService $stock): void
    {
        $areas = Area::where('is_active', true)->orderBy('id')->get();
        if ($areas->isEmpty()) {
            $this->command?->warn('Belum ada area aktif. Jalankan AreaSeeder atau tambah area dulu.');

            return;
        }

        $logistik = User::where('role', User::ROLE_LOGISTIK)->orderBy('id')->first();
        $master = User::where('role', User::ROLE_MASTER)->orderBy('id')->first();

        // [nama, kategori, satuan, isi, harga, stok minimum, status approval]
        $rows = [
            ['Air Mineral Botol 600 ml', 'Minuman', 'dus', 24, 52000, 20, 'approved'],
            ['Air Mineral Gelas 220 ml', 'Minuman', 'dus', 48, 26000, 15, 'approved'],
            ['Teh Melati Siap Minum 350 ml', 'Minuman', 'dus', 24, 72000, 10, 'approved'],
            ['Kopi Susu Sachet 25 g', 'Minuman', 'renteng', 10, 14000, 25, 'approved'],
            ['Minuman Serbuk Jeruk 20 g', 'Minuman', 'renteng', 10, 9000, 20, 'approved'],
            ['Mi Instan Goreng 85 g', 'Makanan', 'dus', 40, 112000, 15, 'approved'],
            ['Mi Instan Kuah Ayam 75 g', 'Makanan', 'dus', 40, 108000, 15, 'approved'],
            ['Biskuit Kelapa 200 g', 'Makanan Ringan', 'pak', 12, 66000, 10, 'approved'],
            ['Keripik Singkong Balado 60 g', 'Makanan Ringan', 'pak', 10, 45000, 10, 'approved'],
            ['Wafer Cokelat 130 g', 'Makanan Ringan', 'pak', 12, 78000, 8, 'approved'],
            ['Kecap Manis Botol 520 ml', 'Bumbu Dapur', 'botol', null, 21000, 30, 'approved'],
            ['Saus Sambal Botol 340 ml', 'Bumbu Dapur', 'botol', null, 16500, 25, 'approved'],
            ['Minyak Goreng Pouch 1 L', 'Bumbu Dapur', 'karton', 12, 205000, 6, 'approved'],
            ['Sabun Cuci Piring 400 ml', 'Kebutuhan Rumah', 'dus', 24, 168000, 5, 'approved'],
            ['Deterjen Bubuk 800 g', 'Kebutuhan Rumah', 'dus', 12, 216000, 5, 'approved'],
            ['Susu Kedelai Kotak 200 ml', 'Minuman', 'dus', 24, 84000, 10, 'pending'],
            ['Kerupuk Udang Mentah 250 g', 'Makanan Ringan', 'pak', 20, 150000, 5, 'pending'],
            ['Permen Mint Toples', 'Makanan Ringan', 'pcs', null, 32000, 10, 'rejected'],
        ];

        $created = 0;
        foreach ($rows as $i => [$name, $category, $unit, $content, $price, $min, $approval]) {
            $product = Product::firstOrCreate(['name' => $name], [
                'category' => $category,
                'unit' => $unit,
                'unit_content' => $content,
                'barcode' => '899'.str_pad((string) (1000000000 + $i * 7919), 10, '0', STR_PAD_LEFT),
                'selling_price' => $price,
                'min_stock' => $min,
                'description' => "Contoh produk {$category} untuk uji coba.",
                'is_active' => true,
                'approval_status' => $approval,
                'approved_by' => $approval === 'pending' ? null : $master?->id,
                'approved_at' => $approval === 'pending' ? null : now()->subDays(20 - $i),
                'rejection_note' => $approval === 'rejected' ? 'Merek dan izin edar belum dilampirkan. Ajukan ulang dengan data lengkap.' : null,
                'created_by' => $logistik?->id,
            ]);
            $created += (int) $product->wasRecentlyCreated;

            // Stok hanya untuk produk disetujui dan hanya sekali (belum ada mutasi).
            if ($approval !== 'approved' || $product->movements()->exists()) {
                continue;
            }

            foreach ($areas as $a => $area) {
                // Variasi: sebagian besar aman; beberapa menipis; 2 habis di area tertentu.
                $isOut = ($i === 3 && $a === 0) || ($i === 9 && $a === min(1, $areas->count() - 1));
                $isLow = ! $isOut && ($i + $a) % 5 === 0;
                $qty = $isLow ? max(1, $min - 2 - $a) : $min * 3 + ($i * 7 + $a * 11) % 40;

                $stock->apply($product, $area, $qty, StockMovementType::StokMasuk, 'Stok awal dari gudang.', by: $logistik);

                if ($isOut) {
                    $stock->apply($product, $area, -$qty, StockMovementType::Penyesuaian, 'Barang rusak saat pengiriman.', by: $logistik);
                }
            }
        }

        $this->command?->info("{$created} produk contoh ditambahkan (".count($rows).' total di daftar contoh).');
    }
}
