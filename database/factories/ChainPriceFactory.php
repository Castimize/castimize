<?php

namespace Database\Factories;

use App\Models\ChainPrice;
use App\Models\ChainSize;
use App\Models\ChainType;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChainPrice>
 */
class ChainPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'material_id' => Material::factory(),
            'chain_type_id' => ChainType::factory(),
            'chain_size_id' => ChainSize::factory(),
            'price' => 17.5,
            'currency_code' => 'USD',
        ];
    }
}
