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
}
