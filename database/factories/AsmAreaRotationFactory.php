<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AsmAreaRotation>
 */
class AsmAreaRotationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asm_id' => User::factory()->asm(),
            'area_id' => Area::factory(),
            'start_date' => self::day(-30),
            'end_date' => null,
            'notes' => null,
        ];
    }

    /** Tanggal relatif dari hari ini (WIB), format Y-m-d. */
    public static function day(int $offset): string
    {
        return CarbonImmutable::now(AsmAreaRotation::TIMEZONE)->addDays($offset)->toDateString();
    }

    public function running(): static
    {
        return $this->state(fn () => ['start_date' => self::day(-30), 'end_date' => null]);
    }

    public function scheduled(): static
    {
        return $this->state(fn () => ['start_date' => self::day(10), 'end_date' => self::day(40)]);
    }

    public function finished(): static
    {
        return $this->state(fn () => ['start_date' => self::day(-90), 'end_date' => self::day(-31)]);
    }
}
