<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\SalesAreaRotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesAreaRotation>
 */
class SalesAreaRotationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sales_id' => User::factory(),
            'area_id' => Area::factory(),
            'start_date' => AsmAreaRotationFactory::day(-30),
            'end_date' => null,
            'notes' => null,
        ];
    }

    public function running(): static
    {
        return $this->state(fn () => ['start_date' => AsmAreaRotationFactory::day(-30), 'end_date' => null]);
    }

    public function scheduled(): static
    {
        return $this->state(fn () => ['start_date' => AsmAreaRotationFactory::day(10), 'end_date' => AsmAreaRotationFactory::day(40)]);
    }

    public function finished(): static
    {
        return $this->state(fn () => ['start_date' => AsmAreaRotationFactory::day(-90), 'end_date' => AsmAreaRotationFactory::day(-31)]);
    }
}
