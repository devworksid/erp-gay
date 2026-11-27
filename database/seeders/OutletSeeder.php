<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * 15 outlet contoh di sekitar Mojokerto: 4 belum order, 5 NOO, 6 ROO, 2 tanpa koordinat.
 * Tidak dipanggil DatabaseSeeder. Jalankan manual:
 *   php artisan db:seed --class=OutletSeeder
 */
class OutletSeeder extends Seeder
{
    public function run(): void
    {
        $areas = Area::where('is_active', true)->orderBy('id')->get();

        if ($areas->isEmpty()) {
            $this->command?->warn('Belum ada area aktif. Jalankan AreaSeeder atau tambah area dulu.');

            return;
        }

        $creatorId = User::where('role', User::ROLE_MASTER)->value('id');
        $now = Carbon::now();

        // [nama, pemilik, tipe, alamat, lat, lng, status, jumlah order, hari sejak order pertama, hari sejak order terakhir]
        $rows = [
            // Belum order (4), 1 tanpa koordinat
            ['Toko Sumber Rejeki', 'Hartono', 'toko', 'Jl. Majapahit No. 112, Mojokerto', -7.4722100, 112.4338200, 'belum_order', 0, null, null],
            ['Warung Bu Siti', 'Siti Aminah', 'warung', 'Jl. Empu Nala No. 8, Mojokerto', -7.4689500, 112.4401300, 'belum_order', 0, null, null],
            ['Agen Berkah Jaya', 'Slamet Riyadi', 'agen', 'Jl. Raya Sooko No. 21, Sooko', null, null, 'belum_order', 0, null, null],
            ['Toko Lancar Abadi', 'Yuliana', 'toko', 'Jl. Gajah Mada No. 45, Mojokerto', -7.4651800, 112.4312900, 'belum_order', 0, null, null],

            // NOO (5), 1 tanpa koordinat
            ['Minimarket Barokah', 'Ahmad Fauzi', 'minimarket', 'Jl. Benteng Pancasila No. 3, Mojokerto', -7.4760300, 112.4357700, 'noo', 1, 12, 12],
            ['Toko Makmur', 'Bambang Sutrisno', 'toko', 'Jl. Pahlawan No. 67, Mojokerto', -7.4703900, 112.4265400, 'noo', 1, 5, 5],
            ['Warung Pak Darto', 'Sudarto', 'warung', 'Jl. Kenanga No. 14, Prajurit Kulon', null, null, 'noo', 1, 20, 20],
            ['Toko Sinar Terang', 'Rina Wati', 'toko', 'Jl. Pemuda No. 30, Mojokerto', -7.4812600, 112.4383100, 'noo', 1, 3, 3],
            ['Toko Dua Saudara', 'Agus Salim', 'lainnya', 'Jl. Bhayangkara No. 9, Mojokerto', -7.4678200, 112.4469800, 'noo', 1, 8, 8],

            // ROO (6)
            ['Toko Maju Jaya', 'Hendra Wijaya', 'toko', 'Jl. Mojopahit No. 201, Mojokerto', -7.4735400, 112.4422500, 'roo', 12, 180, 2],
            ['Agen Sentosa', 'Lukman Hakim', 'agen', 'Jl. Raya Jabon No. 17, Mojoanyar', -7.4598700, 112.4518300, 'roo', 7, 120, 4],
            ['Warung Mbak Tutik', 'Tutik Handayani', 'warung', 'Jl. Kartini No. 5, Mojokerto', -7.4774900, 112.4296700, 'roo', 2, 25, 6],
            ['Minimarket Sejahtera', 'Dewi Lestari', 'minimarket', 'Jl. Surodinawan No. 88, Prajurit Kulon', -7.4839100, 112.4251200, 'roo', 5, 90, 1],
            ['Toko Rukun Tani', 'Mulyono', 'toko', 'Jl. Raya Puri No. 40, Puri', -7.4917300, 112.4462800, 'roo', 3, 45, 10],
            ['Toko Amanah', 'Fatimah', 'toko', 'Jl. Brawijaya No. 76, Mojokerto', -7.4627500, 112.4371400, 'roo', 9, 150, 3],
        ];

        foreach ($rows as $i => [$name, $owner, $type, $address, $lat, $lng, $status, $count, $firstDays, $lastDays]) {
            Outlet::create([
                'name' => $name,
                'owner_name' => $owner,
                'phone' => '0812'.str_pad((string) (34560000 + $i * 1117), 8, '0', STR_PAD_LEFT),
                'type' => $type,
                'area_id' => $areas[$i % $areas->count()]->id,
                'address' => $address,
                'latitude' => $lat,
                'longitude' => $lng,
                'order_status' => $status,
                'order_count' => $count,
                'first_order_at' => $firstDays !== null ? $now->copy()->subDays($firstDays)->setTime(9 + $i % 6, 15) : null,
                'last_order_at' => $lastDays !== null ? $now->copy()->subDays($lastDays)->setTime(10 + $i % 5, 30) : null,
                'is_active' => true,
                'created_by' => $creatorId,
            ]);
        }

        $this->command?->info('15 outlet contoh berhasil ditambahkan.');
    }
}
