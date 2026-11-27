<?php

namespace Database\Seeders;

use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * Task kunjungan contoh untuk kemarin, hari ini, dan besok (WIB).
 * Tidak dipanggil DatabaseSeeder. Jalankan manual:
 *   php artisan db:seed --class=DailyTaskSeeder
 *
 * Butuh outlet (php artisan db:seed --class=OutletSeeder) dan minimal satu akun ASM.
 * Aman dijalankan ulang: task dikunci (tanggal, sales, outlet) lewat updateOrCreate.
 */
class DailyTaskSeeder extends Seeder
{
    private const TZ = 'Asia/Jakarta';

    public function run(): void
    {
        $outletsByArea = Outlet::query()->whereNotNull('area_id')->orderBy('id')->get(['id', 'area_id'])->groupBy('area_id');

        if ($outletsByArea->isEmpty()) {
            $this->command?->warn('Belum ada outlet. Jalankan dulu: php artisan db:seed --class=OutletSeeder');

            return;
        }

        $sales = $this->salesAccounts($outletsByArea->keys()->all());
        if ($sales->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $days = ['kemarin' => $today->subDay(), 'hari_ini' => $today, 'besok' => $today->addDay()];
        $notes = [null, 'Tawarkan promo bulan ini.', null, 'Cek stok rak depan.', null, 'Tagih pembayaran nota sebelumnya.'];
        $cancelledOne = false;
        $created = 0;

        foreach ($days as $key => $day) {
            foreach ($sales->values() as $s => $salesUser) {
                // Area outlet untuk sales ini: area akunnya bila punya outlet, selain itu bergiliran.
                $areaId = $outletsByArea->has($salesUser->area_id) ? $salesUser->area_id : $outletsByArea->keys()[$s % $outletsByArea->count()];
                $areaOutlets = $outletsByArea->get($areaId);
                // 4–6 outlet per sales (sebanyak yang tersedia di areanya), urutan bergeser per hari.
                $take = min($areaOutlets->count(), 4 + ($s + $day->day) % 3);
                $picked = $areaOutlets->slice(($s + $day->day) % max(1, $areaOutlets->count()))
                    ->concat($areaOutlets)->unique('id')->take($take)->values();

                foreach ($picked as $i => $outlet) {
                    $sequence = $i + 1;
                    $data = ['status' => 'dijadwalkan', 'checked_in_at' => null, 'completed_at' => null, 'cancelled_reason' => null];
                    $start = $day->setTime(8, 30)->addMinutes($i * 55); // jam kunjungan WIB

                    if ($key === 'kemarin' && $i < (int) ceil($picked->count() / 2)) {
                        // Kemarin: separuh pertama selesai, sisanya tetap dijadwalkan (= Terlewat).
                        $data = ['status' => 'selesai', 'checked_in_at' => $start, 'completed_at' => $start->addMinutes(25)] + $data;
                    } elseif ($key === 'hari_ini') {
                        if ($i === 0) {
                            $data = ['status' => 'selesai', 'checked_in_at' => $start, 'completed_at' => $start->addMinutes(20)] + $data;
                        } elseif ($i === 1) {
                            $data = ['status' => 'berjalan', 'checked_in_at' => $start] + $data;
                        } elseif (! $cancelledOne && $i === $picked->count() - 1) {
                            $data = ['status' => 'dibatalkan', 'cancelled_reason' => 'Toko tutup hari ini.'] + $data;
                            $cancelledOne = true;
                        }
                    }

                    DailyTask::updateOrCreate(
                        ['task_date' => $day->toDateString(), 'sales_id' => $salesUser->id, 'outlet_id' => $outlet->id],
                        [
                            'area_id' => $outlet->area_id,
                            'asm_id' => $salesUser->asm_id,
                            'sequence' => $sequence,
                            'notes' => $notes[($i + $s) % count($notes)],
                            'created_by' => $salesUser->asm_id,
                            'checked_in_at' => $data['checked_in_at']?->utc(),
                            'completed_at' => $data['completed_at']?->utc(),
                        ] + array_diff_key($data, ['checked_in_at' => 1, 'completed_at' => 1]),
                    );
                    $created++;
                }
            }
        }

        $this->command?->info("{$created} task contoh untuk {$sales->count()} sales (kemarin, hari ini, besok) berhasil disiapkan.");
    }

    /**
     * Akun sales yang dipakai. Jika belum ada sales sama sekali, buat 4 akun contoh
     * (approved, aktif, punya asm_id, created_by ASM) di area yang punya outlet.
     * Akun sales yang sudah ada tidak diubah.
     *
     * @param  list<int>  $areaIds  area yang punya outlet
     * @return Collection<int, User>
     */
    private function salesAccounts(array $areaIds): Collection
    {
        $existing = User::where('role', User::ROLE_SALES)->operational()->orderBy('id')->get();

        if ($existing->isEmpty()) {
            $asms = User::where('role', User::ROLE_ASM)->orderBy('id')->get();
            if ($asms->isEmpty()) {
                $this->command?->warn('Belum ada akun ASM. Tambahkan ASM dulu lewat menu Pengguna.');

                return collect();
            }

            $names = ['Andi Saputra', 'Bayu Pratama', 'Citra Lestari', 'Dimas Nugroho'];
            foreach ($names as $i => $name) {
                $areaId = $areaIds[$i % count($areaIds)];
                // Utamakan ASM yang memegang area itu hari ini (rotasi), selain itu ASM pertama.
                $asmId = AsmAreaRotation::query()->activeOn(AsmAreaRotation::today())->where('area_id', $areaId)->value('asm_id')
                    ?? $asms[$i % $asms->count()]->id;

                User::updateOrCreate(['username' => 'sales.'.strtolower(strtok($name, ' '))], [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'role' => User::ROLE_SALES,
                    'asm_id' => $asmId,
                    'area_id' => $areaId,
                    'phone' => '0813'.str_pad((string) (55500000 + $i * 731), 8, '0', STR_PAD_LEFT),
                    'is_active' => true,
                    'approval_status' => User::APPROVAL_APPROVED,
                    'approved_at' => now(),
                    'joined_at' => now()->subMonths(3)->toDateString(),
                    'position' => User::DEFAULT_POSITIONS[User::ROLE_SALES],
                    'created_by' => $asmId,
                ]);
            }
            $this->command?->info('4 akun sales contoh dibuat (password: password).');
            $existing = User::where('role', User::ROLE_SALES)->operational()->orderBy('id')->get();
        }

        return $existing;
    }
}
