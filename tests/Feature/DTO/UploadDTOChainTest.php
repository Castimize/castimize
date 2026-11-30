<?php

declare(strict_types=1);

namespace Tests\Feature\DTO;

use App\DTO\Order\UploadDTO;
use App\Models\Country;
use App\Models\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UploadDTOChainTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @param  array<int, array{key: string, value: string}>  $extraMeta
     */
    private function lineItem(Material $material, array $extraMeta = []): object
    {
        $meta = array_merge([
            ['key' => 'pa_p3d_filename', 'value' => 'ring.stl'],
            ['key' => 'pa_p3d_model', 'value' => 'abc_ring.stl'],
            ['key' => 'pa_p3d_material', 'value' => sprintf('%s. %s', $material->wp_id, $material->name)],
            ['key' => '_p3d_stats_material_volume', 'value' => '1.5'],
            ['key' => '_p3d_stats_box_volume', 'value' => '3'],
            ['key' => '_p3d_stats_surface_area', 'value' => '4'],
        ], $extraMeta);

        return (object) [
            'id' => 1234,
            'quantity' => 2,
            'subtotal' => '10',
            'subtotal_tax' => '0',
            'total' => '10',
            'total_tax' => '0',
            'meta_data' => array_map(fn (array $item): object => (object) $item, $meta),
        ];
    }

    private function createMaterial(): Material
    {
        Country::firstOrCreate(['alpha2' => 'NL'], ['name' => 'Netherlands', 'alpha3' => 'NLD', 'numeric' => 528]);

        return Model::withoutEvents(fn () => Material::factory()->create(['wp_id' => 900020]));
    }

    #[Test]
    public function it_reads_the_chain_type_and_size_sent_by_wordpress(): void
    {
        $material = $this->createMaterial();

        $dto = UploadDTO::fromWpRequest($this->lineItem($material, [
            ['key' => 'pa_chain_type', 'value' => '18k_yellow_gold'],
            ['key' => 'pa_chain_size', 'value' => '3'],
        ]), 'NL');

        $this->assertSame('18k_yellow_gold', $dto->chainTypeKey);
        $this->assertSame(3, $dto->chainSizeId);
    }

    #[Test]
    public function it_has_no_chain_when_wordpress_sends_none(): void
    {
        $material = $this->createMaterial();

        $dto = UploadDTO::fromWpRequest($this->lineItem($material), 'NL');

        $this->assertNull($dto->chainTypeKey);
        $this->assertNull($dto->chainSizeId);
    }

    #[Test]
    public function it_ignores_empty_chain_values(): void
    {
        $material = $this->createMaterial();

        $dto = UploadDTO::fromWpRequest($this->lineItem($material, [
            ['key' => 'pa_chain_type', 'value' => ''],
            ['key' => 'pa_chain_size', 'value' => ''],
        ]), 'NL');

        $this->assertNull($dto->chainTypeKey);
        $this->assertNull($dto->chainSizeId);
    }
}
