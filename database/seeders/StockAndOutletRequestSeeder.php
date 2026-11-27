<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\OutletChangeRequestService;
use App\Services\StockRequestService;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Contoh pengajuan stok & perubahan outlet untuk halaman Approval. Tidak dipanggil
 * DatabaseSeeder:
 *   php artisan db:seed --class=StockAndOutletRequestSeeder
 *
 * Semua lewat service pengajuan (aturan sama dengan form nanti):
 * - 3 input stok dan 2 edit stok dari Logistik. Satu edit stok diikuti stok masuk
 *   langsung, supaya stok "berubah sejak diajukan" (menguji peringatan di halaman tinjau).
 * - 2 perubahan data outlet dari ASM, salah satunya mengubah koordinat.
 *
 * Butuh: akun Logistik & ASM aktif, produk disetujui & aktif, area aktif, dan outlet
 * (ProductSeeder, OutletSeeder). Aman dijalankan ulang: pengajuan yang masih menunggu
 * untuk data yang sama dilewati.
 */
class StockAndOutletRequestSeeder extends Seeder
{
    public function run(StockRequestService $stockRequests, OutletChangeRequestService $outletChanges, StockService $stock): void
    {
        $logistik = User::query()->operational()->where('role', User::ROLE_LOGISTIK)->orderBy('id')->first();
        $asm = User::query()->operational()->where('role', User::ROLE_ASM)->orderBy('id')->first();
        $products = Product::query()->approved()->active()->orderBy('id')->limit(5)->get();
        $areas = Area::query()->where('is_active', true)->orderBy('id')->get();
        $outlets = Outlet::query()->where('is_active', true)->orderBy('id')->limit(2)->get();

        $missing = array_keys(array_filter([
            'akun Logistik' => ! $logistik,
            'akun ASM' => ! $asm,
            'produk disetujui (ProductSeeder)' => $products->count() < 3,
            'area aktif' => $areas->isEmpty(),
            'outlet (OutletSeeder)' => $outlets->count() < 2,
        ]));
        if ($missing !== []) {
            $this->command?->warn('Belum ada: '.implode(', ', $missing).'. Siapkan dulu lalu jalankan lagi.');

            return;
        }

        $created = 0;
        $try = function (callable $submit) use (&$created) {
            try {
                $submit();
                $created++;
            } catch (ValidationException $e) {
                $this->command?->line('  Dilewati: '.collect($e->errors())->flatten()->first());
            }
        };
        $area = fn (int $i) => $areas[$i % $areas->count()];

        // ---- 3 input stok ----
        $inputs = [[0, 48, 'Barang datang dari supplier (surat jalan SJ-1123).'], [1, 24, 'Kiriman tambahan untuk promo akhir bulan.'], [2, 120, 'Restok rutin mingguan.']];
        foreach ($inputs as [$i, $qty, $reason]) {
            $try(fn () => $stockRequests->submitInput($products[$i], $area($i), $qty, $reason, $logistik));
        }

        // ---- 2 edit stok ----
        // a. Koreksi biasa (hasil stock opname).
        $p = $products[3 % $products->count()];
        $a = $area(1);
        $current = StockRequestService::currentStock($p->id, $a->id);
        $newQty = $current >= 3 ? $current - 3 : $current + 5;
        $try(fn () => $stockRequests->submitEdit($p, $a, $newQty, 'Hasil stock opname: selisih dengan catatan sistem.', $logistik));

        // b. Stok berubah setelah diajukan -> peringatan di halaman tinjau.
        $p = $products[4 % $products->count()];
        $a = $area(0);
        $current = StockRequestService::currentStock($p->id, $a->id);
        $try(function () use ($stockRequests, $stock, $p, $a, $current, $logistik) {
            $stockRequests->submitEdit($p, $a, $current + 10, 'Selisih hitung fisik gudang.', $logistik);
            $stock->apply($p, $a, 6, StockMovementType::StokMasuk, 'Stok masuk langsung (contoh: stok berubah setelah pengajuan edit).', null, $logistik);
        });

        // ---- 2 perubahan data outlet ----
        [$first, $second] = [$outlets[0], $outlets[1]];
        $try(fn () => $outletChanges->submit($first, [
            'owner_name' => trim(($first->owner_name ?? 'Pemilik').' (generasi kedua)'),
            'phone' => '081234567890',
        ], 'Toko sekarang dikelola anak pemilik lama.', $asm));

        $lat = (float) ($second->latitude ?? -7.4722) + 0.0012;
        $lng = (float) ($second->longitude ?? 112.4338) - 0.0009;
        $try(fn () => $outletChanges->submit($second, [
            'address' => trim($second->address).' (pindah ke seberang jalan)',
            'latitude' => $lat,
            'longitude' => $lng,
        ], 'Toko pindah lokasi, titik lama sudah tidak sesuai.', $asm));

        app(ApprovalInboxService::class)->forgetMenuCount();

        $this->command?->info("{$created} pengajuan contoh dibuat (stok & perubahan outlet).");
    }
}
