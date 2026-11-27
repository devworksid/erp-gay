<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AsmAreaRotation;
use App\Models\LeaveRequest;
use App\Models\Outlet;
use App\Models\User;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Absensi contoh untuk semua ASM & Sales aktif. Tidak dipanggil DatabaseSeeder:
 *   php artisan db:seed --class=AttendanceSeeder
 *
 * - 30 hari terakhir s.d. kemarin (hari kerja saja) + hari ini sebagian.
 * - Kebanyakan tepat waktu (masuk 07:30–08:00, pulang 16:30–17:30), beberapa terlambat,
 *   beberapa tidak hadir. Koordinat di sekitar area (rata-rata titik outlet area itu).
 *   Tanpa foto.
 * - 5 pengajuan izin/sakit/cuti approved + 2 pending.
 *
 * Aman dijalankan ulang: absensi dikunci (user, tanggal), izin dikunci (user, tipe, tanggal mulai).
 * Hasil acak tetap sama setiap dijalankan (seed tetap).
 */
class AttendanceSeeder extends Seeder
{
    private const TZ = 'Asia/Jakarta';

    /** Titik cadangan bila area belum punya outlet berkoordinat (Mojokerto). */
    private const DEFAULT_POINT = [-7.4722, 112.4338];

    public function run(): void
    {
        $users = User::query()->operational()
            ->whereIn('role', [User::ROLE_ASM, User::ROLE_SALES])
            ->orderBy('id')
            ->get(['id', 'name', 'role', 'area_id']);

        if ($users->where('role', User::ROLE_SALES)->isEmpty()) {
            $this->command?->warn('Belum ada akun Sales. Jalankan dulu: php artisan db:seed --class=DailyTaskSeeder');

            return;
        }

        mt_srand(20261120);

        $now = CarbonImmutable::now(self::TZ);
        $today = $now->startOfDay();
        $areaOf = $this->areaResolver($users);
        $points = $this->areaPoints();

        // Izin dulu: hari yang tertutup izin approved tidak diberi absensi.
        $leaves = $this->seedLeaves($users, $today);

        $created = 0;
        foreach ($users->values() as $u => $user) {
            $areaId = $areaOf($user);
            [$lat, $lng] = $points->get($areaId, self::DEFAULT_POINT);

            for ($i = 30; $i >= 0; $i--) {
                $day = $today->subDays($i);
                $date = $day->toDateString();

                if (! AttendanceStatusService::isWorkDay($date)) {
                    continue;
                }
                if ($leaves->contains(fn (LeaveRequest $l) => $l->user_id === $user->id && $l->status->value === 'approved' && $l->covers($date))) {
                    continue;
                }

                $roll = mt_rand(1, 100);
                if ($i > 0 && $roll <= 6) {
                    continue; // tidak hadir
                }

                $late = $roll > 6 && $roll <= 16;
                $in = $late
                    ? $day->setTime(8, mt_rand(5, 50))
                    : $day->setTime(7, 30)->addMinutes(mt_rand(0, 30));
                $out = $day->setTime(16, 30)->addMinutes(mt_rand(0, 60));

                if ($i === 0) {
                    // Hari ini: hanya sebagian yang sudah absen (dan hanya bila jamnya sudah lewat).
                    if ($u % 3 === 2 || $in->gt($now)) {
                        continue;
                    }
                    $out = null;
                }

                Attendance::updateOrCreate(
                    ['user_id' => $user->id, 'date' => $date],
                    [
                        'area_id' => $areaId,
                        'check_in_at' => $in->utc(),
                        'check_in_latitude' => $this->jitter($lat),
                        'check_in_longitude' => $this->jitter($lng),
                        'check_out_at' => $out?->utc(),
                        'check_out_latitude' => $out ? $this->jitter($lat) : null,
                        'check_out_longitude' => $out ? $this->jitter($lng) : null,
                        'notes' => $late && mt_rand(0, 1) ? 'Macet di jalan.' : null,
                    ],
                );
                $created++;
            }
        }

        $this->command?->info("{$created} absensi contoh dan {$leaves->count()} pengajuan izin untuk {$users->count()} pengguna berhasil disiapkan.");
    }

    /**
     * @return Collection<int, LeaveRequest>
     */
    private function seedLeaves(Collection $users, CarbonImmutable $today): Collection
    {
        $master = User::query()->where('role', User::ROLE_MASTER)->orderBy('id')->value('id');
        $plans = [
            // [offset hari mulai (dari hari ini), lama hari, tipe, status, alasan]
            [-20, 3, 'cuti', 'approved', 'Cuti tahunan, acara keluarga di luar kota.'],
            [-14, 2, 'sakit', 'approved', 'Demam, ada surat dokter.'],
            [-9, 1, 'izin', 'approved', 'Mengurus dokumen kependudukan.'],
            [-5, 1, 'sakit', 'approved', 'Sakit gigi.'],
            [-2, 2, 'izin', 'approved', 'Menghadiri pernikahan saudara.'],
            [3, 2, 'cuti', 'pending', 'Cuti pribadi.'],
            [6, 1, 'izin', 'pending', 'Keperluan keluarga.'],
        ];

        return collect($plans)->map(function (array $plan, int $i) use ($users, $today, $master) {
            [$offset, $days, $type, $status, $reason] = $plan;
            $user = $users->values()[($i * 2 + 1) % $users->count()];
            $start = $today->addDays($offset);

            return LeaveRequest::updateOrCreate(
                ['user_id' => $user->id, 'type' => $type, 'start_date' => $start->toDateString()],
                [
                    'end_date' => $start->addDays($days - 1)->toDateString(),
                    'reason' => $reason,
                    'status' => $status,
                    'approver_id' => $status === 'approved' ? $master : null,
                    'decided_at' => $status === 'approved' ? $start->subDay()->setTime(9, 0)->utc() : null,
                ],
            );
        });
    }

    /**
     * Area pengguna: area akun, atau (ASM) area rotasi yang berjalan hari ini.
     */
    private function areaResolver(Collection $users): \Closure
    {
        $rotations = AsmAreaRotation::query()
            ->activeOn(AsmAreaRotation::today())
            ->whereIn('asm_id', $users->where('role', User::ROLE_ASM)->pluck('id'))
            ->orderBy('id')
            ->pluck('area_id', 'asm_id');

        return fn (User $user) => $user->area_id ?? $rotations->get($user->id);
    }

    /**
     * Titik tengah tiap area dari rata-rata koordinat outlet.
     *
     * @return Collection<int, array{0: float, 1: float}>
     */
    private function areaPoints(): Collection
    {
        return Outlet::query()
            ->whereNotNull('area_id')->whereNotNull('latitude')->whereNotNull('longitude')
            ->selectRaw('area_id, AVG(latitude) as lat, AVG(longitude) as lng')
            ->groupBy('area_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->area_id => [(float) $row->lat, (float) $row->lng]]);
    }

    /** Geser acak ±~500 m. */
    private function jitter(float $value): float
    {
        return round($value + mt_rand(-450, 450) / 100000, 7);
    }
}
