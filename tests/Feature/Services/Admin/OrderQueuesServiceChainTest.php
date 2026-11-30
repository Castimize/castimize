<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Admin;

use App\Models\ChainSize;
use App\Models\ChainType;
use App\Models\Manufacturer;
use App\Models\ManufacturerChainCost;
use App\Models\Material;
use App\Models\Order;
use App\Models\Upload;
use App\Services\Admin\ChainsService;
use App\Services\Admin\OrderQueuesService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderQueuesServiceChainTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array{0: Upload, 1: Manufacturer, 2: Material, 3: ChainType, 4: ChainSize}
     */
    private function createChainUpload(int $quantity = 2): array
    {
        return Model::withoutEvents(function () use ($quantity): array {
            $material = Material::factory()->create(['wp_id' => 900010]);
            $type = ChainType::factory()->create();
            $size = ChainSize::factory()->create();
            $order = Order::factory()->create(['tax_percentage' => 21]);
            $chain = Upload::factory()->create([
                'order_id' => $order->id,
                'material_id' => $material->id,
                'product_type' => 'chain',
                'chain_type_id' => $type->id,
                'chain_size_id' => $size->id,
                'file_name' => null,
                'model_volume_cc' => null,
                'quantity' => $quantity,
                'customer_lead_time' => 10,
            ]);

            return [$chain, Manufacturer::factory()->create(), $material, $type, $size];
        });
    }

    #[Test]
    public function it_creates_a_purchase_order_for_a_chain_with_the_costs_of_the_manufacturer(): void
    {
        [$chain, $manufacturer, $material, $type, $size] = $this->createChainUpload(2);
        $cost = ManufacturerChainCost::factory()->create([
            'manufacturer_id' => $manufacturer->id,
            'material_id' => $material->id,
            'chain_type_id' => $type->id,
            'chain_size_id' => $size->id,
            'costs' => 9.25,
        ]);

        $orderQueues = (new OrderQueuesService)->storeFromUpload($chain, [$manufacturer]);

        $this->assertCount(1, $orderQueues);
        $this->assertSame($chain->id, $orderQueues[0]->upload_id);
        $this->assertSame($manufacturer->id, $orderQueues[0]->manufacturer_id);
        $this->assertSame($cost->id, $orderQueues[0]->manufacturer_chain_cost_id);
        $this->assertNull($orderQueues[0]->manufacturer_cost_id);
        $this->assertEquals(18.5, $orderQueues[0]->manufacturer_costs);
    }

    #[Test]
    public function it_creates_no_purchase_order_when_the_manufacturer_has_no_costs_for_the_chain(): void
    {
        [$chain, $manufacturer] = $this->createChainUpload();

        $orderQueues = (new OrderQueuesService)->storeFromUpload($chain, [$manufacturer]);

        $this->assertSame([], $orderQueues);
        $this->assertSame(0, $chain->orderQueues()->count());
    }

    #[Test]
    public function it_uses_the_costs_of_the_manufacturer_that_receives_the_purchase_order(): void
    {
        [$chain, $manufacturer, $material, $type, $size] = $this->createChainUpload(1);
        $otherManufacturer = Model::withoutEvents(fn () => Manufacturer::factory()->create());
        ManufacturerChainCost::factory()->create([
            'manufacturer_id' => $otherManufacturer->id,
            'material_id' => $material->id,
            'chain_type_id' => $type->id,
            'chain_size_id' => $size->id,
            'costs' => 5.0,
        ]);
        ManufacturerChainCost::factory()->create([
            'manufacturer_id' => $manufacturer->id,
            'material_id' => $material->id,
            'chain_type_id' => $type->id,
            'chain_size_id' => $size->id,
            'costs' => 7.0,
        ]);

        $orderQueues = (new OrderQueuesService)->storeFromUpload($chain, [$manufacturer]);

        $this->assertEquals(7.0, $orderQueues[0]->manufacturer_costs);
        $this->assertSame($manufacturer->id, app(ChainsService::class)->findManufacturerCost($manufacturer->id, $chain)->manufacturer_id);
    }

    #[Test]
    public function it_does_not_recalculate_manufacturer_costs_of_a_chain_with_a_discount(): void
    {
        [$chain] = $this->createChainUpload();

        (new OrderQueuesService)->recalculateManufacturerCosts($chain);

        $this->assertSame(0, $chain->orderQueues()->count());
    }
}
