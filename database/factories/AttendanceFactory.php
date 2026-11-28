<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: hadir tepat waktu hari ini 07:45–17:00 WIB, TANPA foto dan lokasi (hanya check_in/out_at).
 * Status check_in (tepat_waktu/terlambat) dihitung oleh observer berdasarkan check_in_at.
 * Foto dan lokasi harus ditambahkan manual jika diperlukan (atau pakai state withPhotos()).
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Attendance>
 */
class AttendanceFactory extends Factory
{
    private const TZ = 'Asia/Jakarta';

    public function definition(): array
    {
        $date = CarbonImmutable::now(self::TZ)->toDateString();
        $checkInAt = CarbonImmutable::parse($date.' 07:45', self::TZ)->utc();

        return [
            'user_id' => User::factory(),
            'date' => $date,
            'area_id' => Area::factory(),
            'check_in_at' => $checkInAt,
            'check_in_latitude' => null,
            'check_in_longitude' => null,
            'check_in_photo_path' => null,
            // Status akan dihitung oleh AttendanceObserver berdasarkan check_in_at
            'check_in_status' => null,
            'late_minutes' => null,
            'check_out_at' => CarbonImmutable::parse($date.' 17:00', self::TZ)->utc(),
            'check_out_latitude' => null,
            'check_out_longitude' => null,
            'check_out_photo_path' => null,
        ];
    }

    /** Tanggal + jam masuk/pulang WIB ("HH:MM", null = belum). Status dihitung otomatis. */
    public function on(string $date, ?string $in = '07:45', ?string $out = '17:00'): static
    {
        $state = ['date' => $date];
        
        if ($in) {
            $checkInAt = CarbonImmutable::parse("{$date} {$in}", self::TZ);
            $state['check_in_at'] = $checkInAt->utc();
            // Status dihitung oleh observer
            $state['check_in_status'] = null;
            $state['late_minutes'] = null;
        } else {
            $state['check_in_at'] = null;
            $state['check_in_status'] = null;
            $state['late_minutes'] = null;
        }
        
        $state['check_out_at'] = $out ? CarbonImmutable::parse("{$date} {$out}", self::TZ)->utc() : null;
        
        return $this->state(fn () => $state);
    }
}
