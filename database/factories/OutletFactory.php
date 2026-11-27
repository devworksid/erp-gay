<?php

namespace Database\Factories;

use App\Enums\OutletOrderStatus;
use App\Models\Area;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Outlet>
 */
class OutletFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Toko '.fake()->unique()->lastName(),
            'owner_name' => fake()->name(),
            'phone' => '08'.fake()->numerify('##########'),
            'type' => 'toko',
            'area_id' => Area::factory(),
            'address' => fake()->streetAddress(),
            'latitude' => -7.47 + fake()->randomFloat(4, -0.03, 0.03),
            'longitude' => 112.43 + fake()->randomFloat(4, -0.03, 0.03),
            'order_status' => OutletOrderStatus::BelumOrder,
            'order_count' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withoutLocation(): static
    {
        return $this->state(fn () => ['latitude' => null, 'longitude' => null]);
    }

    public function noo(): static
    {
        return $this->state(fn () => [
            'order_status' => OutletOrderStatus::Noo,
            'order_count' => 1,
            'first_order_at' => now()->subDays(5),
            'last_order_at' => now()->subDays(5),
        ]);
    }

    public function roo(): static
    {
        return $this->state(fn () => [
            'order_status' => OutletOrderStatus::Roo,
            'order_count' => 3,
            'first_order_at' => now()->subDays(60),
            'last_order_at' => now()->subDays(3),
        ]);
    }
}
