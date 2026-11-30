<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\ChainPrice;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\NeedsApiUser;

class PricesApiControllerTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsApiUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpApiUserWithPermissions(['viewPricing']);
    }

    // ========================================
    // calculatePrice() tests
    // ========================================

    #[Test]
    public function it_returns_403_when_user_lacks_permission_for_calculate_price(): void
    {
        $userWithoutPermission = User::factory()->create();
        Sanctum::actingAs($userWithoutPermission);

        $response = $this->postJson(route('api.api.prices.calculate'), [
            'material_id' => 1,
            'model_volume_cc' => 10.5,
            'model_surface_area_cm2' => 20.5,
        ]);

        $response->assertForbidden();
    }

    #[Test]
    public function it_returns_401_when_not_authenticated_for_calculate_price(): void
    {
        $response = $this->postJson(route('api.api.prices.calculate'), [
            'material_id' => 1,
            'model_volume_cc' => 10.5,
            'model_surface_area_cm2' => 20.5,
        ]);

        $response->assertUnauthorized();
    }

    // ========================================
    // calculateShipping() tests
    // ========================================

    #[Test]
    public function it_returns_403_when_user_lacks_permission_for_calculate_shipping(): void
    {
        $userWithoutPermission = User::factory()->create();
        Sanctum::actingAs($userWithoutPermission);

        $response = $this->postJson(route('api.api.prices.calculate.shipping'), [
            'country' => 'NL',
            'uploads' => [],
        ]);

        $response->assertForbidden();
    }

    #[Test]
    public function it_returns_401_when_not_authenticated_for_calculate_shipping(): void
    {
        $response = $this->postJson(route('api.api.prices.calculate.shipping'), [
            'country' => 'NL',
            'uploads' => [],
        ]);

        $response->assertUnauthorized();
    }

    // ========================================
    // chains() tests
    // ========================================

    #[Test]
    public function it_returns_the_chain_options(): void
    {
        $material = Model::withoutEvents(fn () => Material::factory()->create(['wp_id' => 900003]));
        $chainPrice = ChainPrice::factory()->create(['material_id' => $material->id, 'price' => 17.5]);
        Sanctum::actingAs($this->apiUser);

        $response = $this->getJson(route('api.api.prices.chains'));

        $response->assertOk();
        $response->assertJsonFragment([
            'material_wp_id' => 900003,
            'key' => $chainPrice->chainType->wp_key,
            'price' => 17.5,
            'currency_code' => 'USD',
        ]);
    }

    #[Test]
    public function it_returns_403_for_chain_options_when_user_lacks_permission(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('api.api.prices.chains'))->assertForbidden();
    }

    #[Test]
    public function it_returns_401_for_chain_options_when_not_authenticated(): void
    {
        $this->getJson(route('api.api.prices.chains'))->assertUnauthorized();
    }
}
