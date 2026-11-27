<?php

namespace Database\Factories;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $outlet = Outlet::factory()->create();
        $creator = User::factory()->create();
        $orderDate = fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d');
        $dateKey = str_replace('-', '', $orderDate);
        $sequence = str_pad((string) fake()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT);

        return [
            'number' => "SO-{$dateKey}-{$sequence}",
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'visit_id' => null,
            'created_by' => $creator->id,
            'source' => fake()->randomElement(OrderSource::cases()),
            'order_date' => $orderDate,
            'status' => OrderStatus::MenungguVerifikasi,
            'subtotal' => $subtotal = fake()->numberBetween(50000, 1000000),
            'total' => $subtotal,
            'notes' => fake()->optional(0.3)->sentence(),
            'verified_by' => null,
            'verified_at' => null,
            'rejection_note' => null,
            'cancelled_by' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
            'payment_status' => PaymentStatus::BelumBayar,
            'paid_amount' => 0,
        ];
    }

    public function forOutlet(Outlet $outlet): static
    {
        return $this->state(fn () => [
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
        ]);
    }

    public function createdBy(User $user): static
    {
        return $this->state(fn () => ['created_by' => $user->id]);
    }

    public function inArea(Area $area): static
    {
        return $this->state(fn () => ['area_id' => $area->id]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::MenungguVerifikasi,
            'verified_by' => null,
            'verified_at' => null,
        ]);
    }

    public function verified(?User $by = null): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::Terverifikasi,
            'verified_by' => $by?->id ?? User::factory()->asm()->create()->id,
            'verified_at' => now(),
        ]);
    }

    public function rejected(?User $by = null, ?string $note = null): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::Ditolak,
            'verified_by' => $by?->id ?? User::factory()->asm()->create()->id,
            'verified_at' => now(),
            'rejection_note' => $note ?? fake()->sentence(),
        ]);
    }
}
