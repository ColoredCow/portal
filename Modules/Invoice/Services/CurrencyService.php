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
    private const LOOKUP_TIMEOUT = 5;

    private const RATES_KEY = 'usd_exchange_rates';
    private const LAST_KNOWN_RATES_KEY = 'last_known_usd_exchange_rates';

    private const KEEP_RATES_FOR = 4 * 60 * 60;
    private const RETRY_AFTER = 10 * 60;

    private $client;

    /**
     * Uses Guzzle and not the Http helper, because Sentry records the URLs of the helper and this URL holds the key.
     */
    public function __construct(?Client $client = null)
    {
        $this->client = $client ?? new Client();
    }

    /**
     * Rupees for one US dollar, or null when the portal knows no rate.
     */
    public function getCurrentRatesInINR(): ?float
    {
        $rates = $this->getAllCurrentRatesInINR();

        return isset($rates['USDINR']) ? round($rates['USDINR'], 2) : null;
    }

    /**
     * Rates for one US dollar, for example ['USDINR' => 93.61, 'USDEUR' => 0.95, 'USDCHF' => 0.87].
     *
     * A failed lookup never throws. The portal then uses the last known rates,
     * then the default dollar rate, then an empty list.
     */
    public function getAllCurrentRatesInINR(): array
    {
        if (! config('services.currencylayer.access_key')) {
            return $this->defaultRates();
        }

        $rates = Cache::get(self::RATES_KEY);
        if (is_array($rates)) {
            return $rates;
        }

        $rates = $this->fetchDollarRates();
        if ($rates) {
            Cache::put(self::RATES_KEY, $rates, self::KEEP_RATES_FOR);
            Cache::forever(self::LAST_KNOWN_RATES_KEY, $rates);

            return $rates;
        }

        $rates = Cache::get(self::LAST_KNOWN_RATES_KEY) ?? $this->defaultRates();
        Cache::put(self::RATES_KEY, $rates, self::RETRY_AFTER);

        return $rates;
    }

    private function defaultRates(): array
    {
        $rate = config('services.currencylayer.default_rate');

        return is_numeric($rate) ? ['USDINR' => round((float) $rate, 2)] : [];
    }

    /**
     * The free plan gives rates for one euro only, so the dollar rates are worked out from them.
     * Invoices store the dollar rate as it is, so it keeps the six decimals the service uses.
     */
    private function fetchDollarRates(): ?array
    {
        $euroRates = $this->fetchEuroRates();
        if (! $euroRates) {
            return null;
        }

        return [
            'USDINR' => round($euroRates['INR'] / $euroRates['USD'], 6),
            'USDEUR' => round(1 / $euroRates['USD'], 6),
            'USDCHF' => round($euroRates['CHF'] / $euroRates['USD'], 6),
        ];
    }

    private function fetchEuroRates(): ?array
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
            $this->reportFailure('no answer');

            return null;
        }

        $status = $response->getStatusCode();
        $answer = json_decode($response->getBody()->getContents(), true);
        $rates = [];
        foreach (['USD', 'INR', 'CHF'] as $currency) {
            $rates[$currency] = (float) ($answer['rates'][$currency] ?? 0);
        }

        if ($status !== 200 || min($rates) <= 0) {
            $errorCode = $answer['error']['code'] ?? 'none';
            $this->reportFailure("HTTP {$status}, error code {$errorCode}");

            return null;
        }

        return $rates;
    }

    private function reportFailure(string $reason): void
    {
        report(new RuntimeException("Exchange rate lookup failed ({$reason}). The portal uses the last known or default rate."));
    }
}
