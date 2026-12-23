<?php

namespace App\Console\Commands;

use App\Enums\Admin\CurrencyEnum;
use App\Jobs\SyncExchangeRateToExact;
use App\Models\CurrencyHistoryRate;
use AshAllenDesign\LaravelExchangeRates\Classes\ExchangeRate;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GetCurrencyHistoricalRates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'castimize:get-currency-historical-rates {--historical-date=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Get currency historical rates for a day and save to database';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $baseCurrency = config('app.currency');
        $supportedCurrencies = config('app.supported_currencies');
        try {
            $exchangeRates = app(ExchangeRate::class);

            $historicalDate = $this->option('historical-date')
                ? Carbon::parse($this->option('historical-date'))
                : Carbon::now();
            $result = $this->getRatesForBaseCurrency(
                $exchangeRates,
                $baseCurrency,
                $supportedCurrencies,
                $this->option('historical-date') ? $historicalDate : null,
            );

            foreach ($result as $convertCurrency => $rate) {
                $currencyHistoryRate = CurrencyHistoryRate::updateOrCreate(
                    [
                        'base_currency' => $baseCurrency,
                        'convert_currency' => $convertCurrency,
                        'historical_date' => $historicalDate->format('Y-m-d'),
                    ],
                    [
                        'rate' => $rate,
                    ]
                );
                if ($currencyHistoryRate->convert_currency === CurrencyEnum::EUR->value) {
                    SyncExchangeRateToExact::dispatch($currencyHistoryRate)->onQueue('exact');
                }
            }
        } catch (InvalidFormatException|Exception $e) {
            Log::error($e->getMessage().PHP_EOL.$e->getTraceAsString());
            $this->error($e->getMessage());
        }
    }

    /**
     * The exchange rates API plan only allows EUR as base currency, so the rates are requested
     * with EUR as base and converted to the rates of the application's base currency.
     *
     * @param  array<int, string>  $supportedCurrencies
     * @return array<string, float>
     *
     * @throws Exception
     */
    private function getRatesForBaseCurrency(
        ExchangeRate $exchangeRates,
        string $baseCurrency,
        array $supportedCurrencies,
        ?Carbon $date,
    ): array {
        $apiBaseCurrency = CurrencyEnum::EUR->value;
        $requestedCurrencies = array_values(array_unique(array_diff(
            array_merge([$baseCurrency], $supportedCurrencies),
            [$apiBaseCurrency],
        )));

        $apiRates = $date === null
            ? $exchangeRates->exchangeRate(from: $apiBaseCurrency, to: $requestedCurrencies)
            : $exchangeRates->exchangeRate(from: $apiBaseCurrency, to: $requestedCurrencies, date: $date);
        $apiRates[$apiBaseCurrency] = 1.0;

        if (! isset($apiRates[$baseCurrency])) {
            throw new Exception("Exchange rate of base currency {$baseCurrency} not returned by the API");
        }

        $rates = [];
        foreach ($supportedCurrencies as $currency) {
            if (! isset($apiRates[$currency])) {
                throw new Exception("Exchange rate of {$currency} not returned by the API");
            }
            $rates[$currency] = round($apiRates[$currency] / $apiRates[$baseCurrency], 6);
        }

        return $rates;
    }
}
