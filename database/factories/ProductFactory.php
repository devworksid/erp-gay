<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: produk disetujui & aktif. SKU dibuat otomatis oleh model.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Produk '.fake()->unique()->words(2, true),
            'category' => fake()->randomElement(['Minuman', 'Makanan Ringan', 'Bumbu Dapur']),
            'unit' => 'dus',
            'unit_content' => 24,
            'barcode' => fake()->unique()->ean13(),
            'selling_price' => 48000,
            'min_stock' => 10,
            'is_active' => true,
            'approval_status' => 'approved',
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['approval_status' => 'pending', 'approved_at' => null]);
    }

    public function rejected(string $note = 'Data tidak lengkap.'): static
    {
        return $this->state(fn () => ['approval_status' => 'rejected', 'rejection_note' => $note]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
