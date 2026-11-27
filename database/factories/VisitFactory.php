<?php

namespace Database\Factories;

use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->asm(),
            'outlet_id' => Outlet::factory(),
            'area_id' => fn (array $attrs) => Outlet::withTrashed()->find($attrs['outlet_id'])->area_id,
            'status' => 'berjalan',
            'check_in_at' => now(),
            'check_in_latitude' => -7.4722,
            'check_in_longitude' => 112.4338,
            'check_in_accuracy' => 10,
            'check_in_distance' => 20,
            'check_in_photo_path' => 'visits/test/check-in.jpg',
        ];
    }

    public function finished(string $result = 'ada_order'): static
    {
        return $this->state(fn () => ['status' => 'selesai', 'check_out_at' => now()->addMinutes(20), 'result' => $result]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => 'dibatalkan', 'cancel_reason' => 'Salah outlet']);
    }
}
