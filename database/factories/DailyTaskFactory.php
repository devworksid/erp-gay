<?php

namespace Database\Factories;

use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\DailyTask>
 */
class DailyTaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'task_date' => DailyTask::today(),
            'outlet_id' => Outlet::factory(),
            // Area task = area outlet.
            'area_id' => fn (array $attrs) => Outlet::withTrashed()->find($attrs['outlet_id'])->area_id,
            'sales_id' => User::factory(), // role default: sales
            'sequence' => 1,
            'status' => 'dijadwalkan',
        ];
    }

    public function onDate(string $date): static
    {
        return $this->state(fn () => ['task_date' => $date]);
    }

    public function running(): static
    {
        return $this->state(fn () => ['status' => 'berjalan', 'checked_in_at' => now()->subHour()]);
    }

    public function done(): static
    {
        return $this->state(fn () => ['status' => 'selesai', 'checked_in_at' => now()->subHours(2), 'completed_at' => now()->subHour()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => 'dibatalkan', 'cancelled_reason' => 'Toko tutup']);
    }
}
