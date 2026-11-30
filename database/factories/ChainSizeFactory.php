<?php

namespace Database\Factories;

use App\Models\ChainSize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChainSize>
 */
class ChainSizeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $length = fake()->unique()->numberBetween(30, 90);

        return [
            'name' => sprintf('%d cm', $length),
            'length' => $length,
            'unit' => 'cm',
            'weight_grams' => 3.5,
            'active' => true,
        ];
    }
}
