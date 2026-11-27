<?php

namespace Database\Factories;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: izin 1 hari (hari ini), masih menunggu.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    public function definition(): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        return [
            'user_id' => User::factory(),
            'type' => 'izin',
            'start_date' => $today,
            'end_date' => $today,
            'reason' => 'Keperluan keluarga.',
            'status' => 'pending',
        ];
    }

    public function between(string $start, ?string $end = null): static
    {
        return $this->state(fn () => ['start_date' => $start, 'end_date' => $end ?? $start]);
    }

    public function type(string $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => 'approved', 'decided_at' => now()]);
    }

    public function rejected(string $note = 'Tidak memenuhi syarat.'): static
    {
        return $this->state(fn () => ['status' => 'rejected', 'decided_at' => now(), 'rejection_note' => $note]);
    }
}
