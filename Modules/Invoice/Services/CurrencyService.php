<?php

namespace Modules\Invoice\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Cache;
use Modules\Invoice\Contracts\CurrencyServiceContract;
use RuntimeException;

class CurrencyService implements CurrencyServiceContract
{
    // Exchange Rate API, see https://docs.apilayer.com/apilayer/docs/exchange-rate-api
    private const LOOKUP_URL = 'https://api.apilayer.net/exchangerate/latest';
    private const LOOKUP_TIMEOUT = 10;

    private const RATES_KEY = 'usd_exchange_rates';
    private const KEEP_RATES_FOR = 4 * 60 * 60;

    private $client;

    /**
     * Uses Guzzle and not the Http helper, because Sentry records the URLs of the helper and this URL holds the key.
     */
    public function __construct(?Client $client = null)
    {
        $this->client = $client ?? new Client();
    }

    /**
     * Rupees for one US dollar.
     */
    public function getCurrentRatesInINR()
    {
        return round($this->getAllCurrentRatesInINR()['USDINR'], 2);
    }

    /**
     * Rates for one US dollar, for example ['USDINR' => 93.61, 'USDEUR' => 0.95, 'USDCHF' => 0.87].
     */
    public function getAllCurrentRatesInINR()
    {
        if (! config('services.currencylayer.access_key')) {
            return ['USDINR' => round((float) config('services.currencylayer.default_rate'), 2)];
        }

        return Cache::remember(self::RATES_KEY, self::KEEP_RATES_FOR, function () {
            return $this->fetchDollarRates();
        });
    }

    /**
     * The free plan gives rates for one euro only, so the dollar rates are worked out from them.
     * Invoices store the dollar rate as it is, so it keeps the six decimals the service uses.
     */
    private function fetchDollarRates(): array
    {
        $euroRates = $this->fetchEuroRates();

        return [
            'USDINR' => round($euroRates['INR'] / $euroRates['USD'], 6),
            'USDEUR' => round(1 / $euroRates['USD'], 6),
            'USDCHF' => round($euroRates['CHF'] / $euroRates['USD'], 6),
        ];
    }

    private function fetchEuroRates(): array
    {
        try {
            $response = $this->client->get(self::LOOKUP_URL, [
                'query' => [
                    'access_key' => config('services.currencylayer.access_key'),
                    'symbols' => 'USD,INR,CHF',
                ],
                'timeout' => self::LOOKUP_TIMEOUT,
                'http_errors' => false,
            ]);
        } catch (GuzzleException $exception) {
            // The original message holds the URL with the key, so it is not passed on.
            throw new RuntimeException('Exchange rate lookup failed (no answer).');
        }

        $status = $response->getStatusCode();
        $answer = json_decode($response->getBody()->getContents(), true);
        $rates = $answer['rates'] ?? [];
        if ($status !== 200 || empty($rates['USD']) || empty($rates['INR']) || empty($rates['CHF'])) {
            $errorCode = $answer['error']['code'] ?? 'none';

            throw new RuntimeException("Exchange rate lookup failed (HTTP {$status}, error code {$errorCode}).");
        }

        return $rates;
    }
}
