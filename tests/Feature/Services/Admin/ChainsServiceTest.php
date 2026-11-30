<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Admin;

use App\Enums\Admin\UploadProductTypesEnum;
use App\Models\ChainPrice;
use App\Models\ChainSize;
use App\Models\ChainType;
use App\Models\Manufacturer;
use App\Models\ManufacturerChainCost;
use App\Models\Material;
use App\Models\Order;
use App\Models\Upload;
use App\Services\Admin\ChainsService;
use App\Services\Admin\CurrencyService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChainsServiceTest extends TestCase
{
    use DatabaseTransactions;

    private ChainsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ChainsService;
    }

    private function createParentUpload(Material $material, string $currencyCode = 'USD', int $quantity = 2): Upload
    {
        return Model::withoutEvents(function () use ($material, $currencyCode, $quantity): Upload {
            $order = Order::factory()->create(['tax_percentage' => 21]);

            return Upload::factory()->create([
                'order_id' => $order->id,
                'material_id' => $material->id,
                'material_name' => $material->name,
                'currency_code' => $currencyCode,
                'quantity' => $quantity,
            ]);
        });
    }

    /**
     * @return array{0: Material, 1: ChainType, 2: ChainSize, 3: ChainPrice}
     */
    private function createChainPrice(float $price = 17.5): array
    {
        return Model::withoutEvents(function () use ($price): array {
            $material = Material::factory()->create(['wp_id' => 900001]);
            $type = ChainType::factory()->create(['wp_key' => 'gold_'.uniqid()]);
            $size = ChainSize::factory()->create();
            $chainPrice = ChainPrice::factory()->create([
                'material_id' => $material->id,
                'chain_type_id' => $type->id,
                'chain_size_id' => $size->id,
                'price' => $price,
            ]);

            return [$material, $type, $size, $chainPrice];
        });
    }

    #[Test]
    public function it_only_offers_materials_that_have_chain_prices(): void
    {
        [$material, $type, $size] = $this->createChainPrice();
        $materialWithoutChains = Model::withoutEvents(fn () => Material::factory()->create(['wp_id' => 900002]));

        $options = $this->service->getOptions();

        $this->assertNotNull($options->firstWhere('material_wp_id', $material->wp_id));
        $this->assertNull($options->firstWhere('material_wp_id', $materialWithoutChains->wp_id));
        $materialOptions = $options->firstWhere('material_wp_id', $material->wp_id);
        $this->assertSame($type->wp_key, $materialOptions['types'][0]['key']);
        $this->assertSame($size->id, $materialOptions['types'][0]['sizes'][0]['id']);
        $this->assertEquals(17.5, $materialOptions['types'][0]['sizes'][0]['price']);
    }

    #[Test]
    public function it_hides_inactive_types_and_sizes(): void
    {
        [$material, $type] = $this->createChainPrice();
        $type->update(['active' => false]);

        $options = $this->service->getOptions();

        $this->assertNull($options->firstWhere('material_wp_id', $material->wp_id));
    }

    #[Test]
    public function it_creates_a_chain_order_line_next_to_the_model(): void
    {
        [$material, $type, $size] = $this->createChainPrice(17.5);
        $parent = $this->createParentUpload($material, 'USD', 2);

        $chain = $this->service->createChainUpload($parent, $type->wp_key, $size->id);

        $this->assertNotNull($chain);
        $this->assertSame(UploadProductTypesEnum::Chain->value, $chain->product_type);
        $this->assertSame($parent->id, $chain->parent_upload_id);
        $this->assertSame($parent->order_id, $chain->order_id);
        $this->assertSame($type->id, $chain->chain_type_id);
        $this->assertSame($size->id, $chain->chain_size_id);
        $this->assertSame(2, $chain->quantity);
        $this->assertEquals(35.0, $chain->total);
        $this->assertEquals(7.35, $chain->total_tax);
        $this->assertNull($chain->file_name);
        $this->assertTrue($chain->isChain());
        $this->assertFalse($parent->isChain());
    }

    #[Test]
    public function it_converts_the_chain_price_to_the_currency_of_the_order(): void
    {
        [$material, $type, $size] = $this->createChainPrice(10.0);
        $parent = $this->createParentUpload($material, 'EUR', 1);
        $currencyService = Mockery::mock(CurrencyService::class);
        $currencyService->shouldReceive('convertCurrency')->once()->with('USD', 'EUR', 10.0)->andReturn(8.6);
        $this->app->instance(CurrencyService::class, $currencyService);

        $chain = $this->service->createChainUpload($parent, $type->wp_key, $size->id);

        $this->assertEquals(8.6, $chain->total);
        $this->assertSame('EUR', $chain->currency_code);
    }

    #[Test]
    public function it_creates_no_chain_without_a_type_or_size(): void
    {
        [$material] = $this->createChainPrice();
        $parent = $this->createParentUpload($material);

        $this->assertNull($this->service->createChainUpload($parent, null, null));
        $this->assertNull($this->service->createChainUpload($parent, 'gold', null));
        $this->assertSame(0, Upload::where('parent_upload_id', $parent->id)->count());
    }

    #[Test]
    public function it_creates_no_chain_when_there_is_no_price_for_the_combination(): void
    {
        [$material, $type] = $this->createChainPrice();
        $otherSize = Model::withoutEvents(fn () => ChainSize::factory()->create());
        $parent = $this->createParentUpload($material);

        $chain = $this->service->createChainUpload($parent, $type->wp_key, $otherSize->id);

        $this->assertNull($chain);
        $this->assertSame(0, Upload::where('parent_upload_id', $parent->id)->count());
    }

    #[Test]
    public function it_finds_the_active_manufacturer_costs_of_a_chain(): void
    {
        [$material, $type, $size] = $this->createChainPrice();
        $parent = $this->createParentUpload($material);
        $chain = $this->service->createChainUpload($parent, $type->wp_key, $size->id);
        $manufacturer = Model::withoutEvents(fn () => Manufacturer::factory()->create());
        $cost = ManufacturerChainCost::factory()->create([
            'manufacturer_id' => $manufacturer->id,
            'material_id' => $material->id,
            'chain_type_id' => $type->id,
            'chain_size_id' => $size->id,
            'costs' => 9.25,
        ]);

        $this->assertSame($cost->id, $this->service->findManufacturerCost($manufacturer->id, $chain)->id);

        $cost->update(['active' => false]);
        $this->assertNull($this->service->findManufacturerCost($manufacturer->id, $chain));
    }
}
