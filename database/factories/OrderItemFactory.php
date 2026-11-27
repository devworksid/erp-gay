<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $product = Product::factory()->create();
        $quantity = fake()->numberBetween(1, 10);
        $unitPrice = $product->selling_price ?? fake()->numberBetween(5000, 50000);
        $lineTotal = $quantity * $unitPrice;

        return [
            'order_id' => Order::factory(),
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit' => $product->unit_label ?? 'Pcs',
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
        ];
    }

    public function forOrder(Order $order): static
    {
        return $this->state(fn () => ['order_id' => $order->id]);
    }

    public function forProduct(Product $product): static
    {
        return $this->state(fn () => [
            'product_id' => $product->id,
            'unit' => $product->unit_label,
            'unit_price' => $product->selling_price,
        ]);
    }

    public function quantity(int $qty): static
    {
        return $this->state(function (array $attributes) use ($qty) {
            $unitPrice = $attributes['unit_price'] ?? 10000;
            return [
                'quantity' => $qty,
                'line_total' => $qty * $unitPrice,
            ];
        });
    }
}
