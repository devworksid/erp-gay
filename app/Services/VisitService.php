<?php

namespace App\Services;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitResult;
use App\Enums\VisitStatus;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Support\AsmScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Logika inti Check-In & Visit Outlet, dipakai SEMUA role (ASM sekarang, Sales nanti).
 * Aturan dari config/visits.php. Semua perubahan dalam DB::transaction + lockForUpdate.
 * Waktu selalu jam server (now()), bukan jam HP.
 *
 * - Satu user hanya boleh punya satu kunjungan berjalan.
 * - Outlet harus boleh dikunjungi user (ASM: area AsmScope; Sales: area kerja hari ini) & aktif.
 * - Akurasi GPS <= max_gps_accuracy_meters; jarak (haversine) <= max_distance_meters.
 * - Task DIJADWALKAN milik user untuk outlet itu hari ini -> ditautkan & menjadi berjalan.
 *   Selesai -> task selesai; batal -> task kembali dijadwalkan.
 *
 * Pelanggaran aturan -> ValidationException (field: location, accuracy, visit, outlet, result).
 */
class VisitService
{
    public const EARTH_RADIUS_METERS = 6371000;

    // ------------------------------------------------------------------
    // Aturan & helper (juga dipakai controller/view)
    // ------------------------------------------------------------------

    /** Jarak dua titik (meter), rumus haversine. */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_METERS * asin(min(1.0, sqrt($a)));
    }

    public static function maxDistance(): int
    {
        return (int) config('visits.max_distance_meters', 100);
    }

    public static function maxAccuracy(): int
    {
        return (int) config('visits.max_gps_accuracy_meters', 100);
    }

    public static function disk(): string
    {
        return (string) config('visits.disk', 'local');
    }

    /** Kunjungan berjalan milik user (maksimal satu). */
    public function activeVisitFor(User $user): ?Visit
    {
        return Visit::query()->where('user_id', $user->id)->running()->latest('check_in_at')->first();
    }

    /**
     * Query outlet yang boleh dikunjungi user (aktif, tidak terhapus, di area user).
     * ASM: area dari AsmScope. Sales: area kerja hari ini (User::currentArea()).
     */
    public function visitableOutlets(User $user): Builder
    {
        $query = Outlet::query()->active();

        if ($user->isAsm()) {
            return AsmScope::for($user)->applyAreaScope($query);
        }

        if ($user->isSales()) {
            $areaId = $user->currentArea()?->id;

            return $areaId ? $query->where('area_id', $areaId) : $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('1 = 0');
    }

    public function canVisit(User $user, Outlet $outlet): bool
    {
        return $this->visitableOutlets($user)->whereKey($outlet->id)->exists();
    }

    /** Task dijadwalkan milik user untuk outlet itu hari ini (yang akan ditautkan saat check-in). */
    public function plannedTask(User $user, Outlet $outlet): ?DailyTask
    {
        return DailyTask::query()
            ->forSales($user->id)
            ->onDate(DailyTask::today())
            ->where('outlet_id', $outlet->id)
            ->where('status', DailyTaskStatus::Dijadwalkan->value)
            ->first();
    }

    // ------------------------------------------------------------------
    // Check-in
    // ------------------------------------------------------------------

    public function checkIn(User $user, Outlet $outlet, float $lat, float $lng, float $accuracy, UploadedFile $photo): Visit
    {
        $path = null;

        try {
            return DB::transaction(function () use ($user, $outlet, $lat, $lng, $accuracy, $photo, &$path) {
                // Kunci baris user supaya dua check-in bersamaan tidak lolos keduanya.
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                if (Visit::query()->where('user_id', $user->id)->running()->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['visit' => 'Masih ada kunjungan yang berjalan. Selesaikan atau batalkan dulu.']);
                }

                $outlet = Outlet::query()->whereKey($outlet->id)->first();
                if ($outlet === null || ! $this->canVisit($user, $outlet)) {
                    throw ValidationException::withMessages(['outlet' => 'Outlet tidak aktif atau di luar area Anda.']);
                }

                if ($accuracy > self::maxAccuracy()) {
                    throw ValidationException::withMessages([
                        'accuracy' => 'Akurasi GPS rendah (±'.(int) round($accuracy).' m, maks '.self::maxAccuracy().' m). Tunggu sebentar lalu coba lagi.',
                    ]);
                }

                [$distance, $outside, $noLocation] = $this->checkDistance($outlet, $lat, $lng);

                $task = DailyTask::query()
                    ->forSales($user->id)
                    ->onDate(DailyTask::today())
                    ->where('outlet_id', $outlet->id)
                    ->where('status', DailyTaskStatus::Dijadwalkan->value)
                    ->lockForUpdate()
                    ->first();

                if ($task === null && ! config('visits.allow_unplanned', true)) {
                    throw ValidationException::withMessages(['outlet' => 'Tidak ada task untuk outlet ini hari ini.']);
                }

                $now = now();
                $path = $this->storePhoto($photo, $user, 'check-in');

                $visit = Visit::create([
                    'user_id' => $user->id,
                    'outlet_id' => $outlet->id,
                    'daily_task_id' => $task?->id,
                    'area_id' => $outlet->area_id,
                    'status' => VisitStatus::Berjalan,
                    'check_in_at' => $now,
                    'check_in_latitude' => $lat,
                    'check_in_longitude' => $lng,
                    'check_in_accuracy' => round($accuracy, 1),
                    'check_in_distance' => $distance === null ? null : round($distance, 1),
                    'check_in_photo_path' => $path,
                    'outside_radius' => $outside,
                    'no_outlet_location' => $noLocation,
                ]);

                $task?->update(['status' => DailyTaskStatus::Berjalan, 'checked_in_at' => $now]);

                return $visit;
            });
        } catch (Throwable $e) {
            // Transaksi gagal: buang foto yang sudah tersimpan.
            if ($path !== null) {
                Storage::disk(self::disk())->delete($path);
            }
            throw $e;
        }
    }

    /**
     * Jarak ke outlet & tanda-tandanya. Melempar ValidationException bila aturan dilanggar.
     *
     * @return array{0: ?float, 1: bool, 2: bool} [jarak meter|null, di luar radius, tanpa titik outlet]
     */
    public function checkDistance(Outlet $outlet, float $lat, float $lng): array
    {
        if ($outlet->latitude === null || $outlet->longitude === null) {
            if (! config('visits.allow_without_outlet_location', true)) {
                throw ValidationException::withMessages(['location' => 'Outlet belum punya titik lokasi, check-in tidak bisa dilakukan.']);
            }

            return [null, false, true];
        }

        $distance = self::distanceMeters($lat, $lng, (float) $outlet->latitude, (float) $outlet->longitude);
        $outside = $distance > self::maxDistance();

        if ($outside && ! config('visits.allow_outside_radius', false)) {
            throw ValidationException::withMessages([
                'location' => 'Anda berada '.Visit::formatDistance($distance).' dari outlet (maks '.self::maxDistance().' m). Dekati outlet lalu coba lagi.',
            ]);
        }

        return [$distance, $outside, false];
    }

    // ------------------------------------------------------------------
    // Selesai & batal
    // ------------------------------------------------------------------

    /**
     * @param  list<UploadedFile>  $photos  foto tambahan (maks config visits.max_extra_photos)
     */
    public function finish(Visit $visit, VisitResult|string $result, ?string $notes, array $photos = [], ?float $lat = null, ?float $lng = null): Visit
    {
        $result = $result instanceof VisitResult ? $result : VisitResult::from($result);
        $notes = $this->clean($notes);
        $stored = [];

        try {
            return DB::transaction(function () use ($visit, $result, $notes, $photos, $lat, $lng, &$stored) {
                $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

                if (! $visit->isRunning()) {
                    throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah tidak berjalan.']);
                }
                if ($result === VisitResult::Lainnya && $notes === null) {
                    throw ValidationException::withMessages(['notes' => 'Catatan wajib diisi untuk hasil Lainnya.']);
                }
                if (count($photos) > (int) config('visits.max_extra_photos', 3)) {
                    throw ValidationException::withMessages(['photos' => 'Maksimal '.config('visits.max_extra_photos', 3).' foto tambahan.']);
                }

                $user = User::withTrashed()->find($visit->user_id);
                foreach ($photos as $photo) {
                    $path = $this->storePhoto($photo, $user, 'tambahan');
                    $stored[] = $path;
                    VisitPhoto::create(['visit_id' => $visit->id, 'path' => $path, 'type' => 'tambahan']);
                }

                $now = now();
                $visit->update([
                    'status' => VisitStatus::Selesai,
                    'result' => $result,
                    'notes' => $notes,
                    'check_out_at' => $now,
                    'check_out_latitude' => $lat,
                    'check_out_longitude' => $lng,
                ]);

                if ($visit->daily_task_id) {
                    $task = DailyTask::query()->lockForUpdate()->find($visit->daily_task_id);
                    if ($task && $task->status === DailyTaskStatus::Berjalan) {
                        $task->update(['status' => DailyTaskStatus::Selesai, 'completed_at' => $now]);
                    }
                }

                return $visit;
            });
        } catch (Throwable $e) {
            Storage::disk(self::disk())->delete($stored);
            throw $e;
        }
    }

    /** Batalkan kunjungan berjalan (mis. salah outlet). Task tertaut kembali dijadwalkan. */
    public function cancel(Visit $visit, string $reason): Visit
    {
        $reason = $this->clean($reason);
        if ($reason === null) {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);
        }

        return DB::transaction(function () use ($visit, $reason) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if (! $visit->isRunning()) {
                throw ValidationException::withMessages(['visit' => 'Hanya kunjungan yang berjalan yang bisa dibatalkan.']);
            }

            $visit->update(['status' => VisitStatus::Dibatalkan, 'cancel_reason' => $reason]);

            if ($visit->daily_task_id) {
                $task = DailyTask::query()->lockForUpdate()->find($visit->daily_task_id);
                if ($task && $task->status === DailyTaskStatus::Berjalan) {
                    $task->update(['status' => DailyTaskStatus::Dijadwalkan, 'checked_in_at' => null]);
                }
            }

            return $visit;
        });
    }

    // ------------------------------------------------------------------

    /** Simpan foto ke disk privat: visits/{Y}/{m}/{user}/{jenis}-{uuid}.{ext}. */
    private function storePhoto(UploadedFile $photo, ?User $user, string $kind): string
    {
        $ext = strtolower($photo->guessExtension() ?: $photo->getClientOriginalExtension() ?: 'jpg');
        $dir = 'visits/'.now()->format('Y/m').'/'.($user?->id ?? 0);

        return Storage::disk(self::disk())->putFileAs($dir, $photo, $kind.'-'.Str::uuid().'.'.$ext);
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
