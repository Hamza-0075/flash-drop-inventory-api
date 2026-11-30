<?php

namespace Database\Factories;

use App\Models\Drop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Drop>
 */
class DropFactory extends Factory
{
    protected $model = Drop::class;

    public function definition(): array
    {
        $startsAt = now()->subHour();

        return [
            'title' => fake()->words(3, true),
            'sku' => fake()->unique()->bothify('FLASH-####-????'),
            'price_cents' => fake()->numberBetween(500, 10000),
            'total_stock' => 100,
            'available_stock' => 100,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDay(),
        ];
    }

    public function upcoming(): static
    {
        return $this->state(fn() => [
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn() => [
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);
    }

    public function soldOut(): static
    {
        return $this->state(fn() => [
            'total_stock' => 100,
            'available_stock' => 0,
        ]);
    }
}
