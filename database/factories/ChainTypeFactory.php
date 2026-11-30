<?php

namespace Database\Factories;

use App\Models\ChainType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChainType>
 */
class ChainTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => ucfirst($name),
            'wp_key' => str_replace(' ', '_', $name),
            'description' => fake()->sentence(),
            'active' => true,
        ];
    }
}
