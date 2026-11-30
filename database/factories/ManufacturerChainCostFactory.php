<?php

namespace Database\Factories;

use App\Models\ChainSize;
use App\Models\ChainType;
use App\Models\Manufacturer;
use App\Models\ManufacturerChainCost;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManufacturerChainCost>
 */
class ManufacturerChainCostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'manufacturer_id' => Manufacturer::factory(),
            'material_id' => Material::factory(),
            'chain_type_id' => ChainType::factory(),
            'chain_size_id' => ChainSize::factory(),
            'costs' => 9.25,
            'currency_code' => 'USD',
            'active' => true,
        ];
    }
}
