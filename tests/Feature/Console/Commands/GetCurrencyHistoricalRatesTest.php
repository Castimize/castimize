<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Jobs\SyncExchangeRateToExact;
use App\Models\CurrencyHistoryRate;
use AshAllenDesign\LaravelExchangeRates\Classes\ExchangeRate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GetCurrencyHistoricalRatesTest extends TestCase
{
    use DatabaseTransactions;

    private MockInterface $exchangeRateMock;

    /**
     * @var array<string, mixed>
     */
    private array $requestedWith = [];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['app.currency' => 'USD', 'app.supported_currencies' => ['EUR', 'GBP']]);

        $this->exchangeRateMock = Mockery::mock(ExchangeRate::class);
        $this->app->instance(ExchangeRate::class, $this->exchangeRateMock);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The API only accepts EUR as base currency, so it answers with rates relative to EUR.
     *
     * @param  array<string, float>  $rates
     */
    private function apiReturns(array $rates): void
    {
        $this->exchangeRateMock
            ->shouldReceive('exchangeRate')
            ->once()
            ->andReturnUsing(function (...$arguments) use ($rates): array {
                $this->requestedWith = $arguments;

                return $rates;
            });
    }

    #[Test]
    public function it_requests_the_rates_with_eur_as_base_currency(): void
    {
        $this->apiReturns(['USD' => 1.066587, 'GBP' => 0.837548]);

        $this->artisan('castimize:get-currency-historical-rates')->assertSuccessful();

        $this->assertSame('EUR', $this->requestedWith['from'] ?? $this->requestedWith[0]);
        $this->assertEqualsCanonicalizing(['USD', 'GBP'], $this->requestedWith['to'] ?? $this->requestedWith[1]);
    }

    #[Test]
    public function it_stores_the_rates_converted_to_the_base_currency(): void
    {
        $this->apiReturns(['USD' => 1.066587, 'GBP' => 0.837548]);

        $this->artisan('castimize:get-currency-historical-rates')->assertSuccessful();

        $this->assertDatabaseHas('currency_history_rates', [
            'base_currency' => 'USD',
            'convert_currency' => 'EUR',
            'rate' => round(1 / 1.066587, 6),
        ]);
        $this->assertDatabaseHas('currency_history_rates', [
            'base_currency' => 'USD',
            'convert_currency' => 'GBP',
            'rate' => round(0.837548 / 1.066587, 6),
        ]);
    }

    #[Test]
    public function it_requests_the_rates_for_the_historical_date(): void
    {
        $this->apiReturns(['USD' => 1.04, 'GBP' => 0.83]);

        $this->artisan('castimize:get-currency-historical-rates', ['--historical-date' => '2025-01-15'])->assertSuccessful();

        $this->assertSame('2025-01-15', $this->requestedWith['date']->format('Y-m-d'));
        $this->assertDatabaseHas('currency_history_rates', [
            'base_currency' => 'USD',
            'convert_currency' => 'EUR',
            'historical_date' => '2025-01-15',
            'rate' => round(1 / 1.04, 6),
        ]);
    }

    #[Test]
    public function it_updates_an_existing_rate_instead_of_creating_a_duplicate(): void
    {
        CurrencyHistoryRate::factory()->create([
            'base_currency' => 'USD',
            'convert_currency' => 'EUR',
            'rate' => 0.90,
            'historical_date' => '2025-01-15',
        ]);
        $this->apiReturns(['USD' => 1.04, 'GBP' => 0.83]);

        $this->artisan('castimize:get-currency-historical-rates', ['--historical-date' => '2025-01-15'])->assertSuccessful();

        $this->assertSame(1, CurrencyHistoryRate::where([
            'base_currency' => 'USD',
            'convert_currency' => 'EUR',
            'historical_date' => '2025-01-15',
        ])->count());
        $this->assertDatabaseHas('currency_history_rates', ['convert_currency' => 'EUR', 'historical_date' => '2025-01-15', 'rate' => round(1 / 1.04, 6)]);
    }

    #[Test]
    public function it_dispatches_the_exact_sync_for_the_eur_rate_only(): void
    {
        $this->apiReturns(['USD' => 1.066587, 'GBP' => 0.837548]);

        $this->artisan('castimize:get-currency-historical-rates')->assertSuccessful();

        Queue::assertPushedOn('exact', SyncExchangeRateToExact::class);
        Queue::assertPushed(SyncExchangeRateToExact::class, 1);
    }

    #[Test]
    public function it_stores_nothing_when_the_api_misses_a_currency(): void
    {
        $this->apiReturns(['USD' => 1.066587]);

        $this->artisan('castimize:get-currency-historical-rates', ['--historical-date' => '2025-02-01']);

        $this->assertSame(0, CurrencyHistoryRate::where('historical_date', '2025-02-01')->count());
        Queue::assertNotPushed(SyncExchangeRateToExact::class);
    }
}
