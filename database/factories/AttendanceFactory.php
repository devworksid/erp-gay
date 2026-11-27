<?php

namespace Database\Factories;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: hadir hari ini 07:45–17:00 WIB.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Attendance>
 */
class AttendanceFactory extends Factory
{
    private const TZ = 'Asia/Jakarta';

    public function definition(): array
    {
        $date = CarbonImmutable::now(self::TZ)->toDateString();

        return [
            'user_id' => User::factory(),
            'date' => $date,
            'check_in_at' => CarbonImmutable::parse($date.' 07:45', self::TZ)->utc(),
            'check_out_at' => CarbonImmutable::parse($date.' 17:00', self::TZ)->utc(),
        ];
    }

    /** Tanggal + jam masuk/pulang WIB ("HH:MM", null = belum). */
    public function on(string $date, ?string $in = '07:45', ?string $out = '17:00'): static
    {
        return $this->state(fn () => [
            'date' => $date,
            'check_in_at' => $in ? CarbonImmutable::parse("{$date} {$in}", self::TZ)->utc() : null,
            'check_out_at' => $out ? CarbonImmutable::parse("{$date} {$out}", self::TZ)->utc() : null,
        ]);
    }
}
