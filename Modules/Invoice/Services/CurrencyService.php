<?php

namespace Modules\Invoice\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Invoice\Contracts\CurrencyServiceContract;
use RuntimeException;

class CurrencyService implements CurrencyServiceContract
{
    private const LOOKUP_URL = 'https://api.apilayer.com/currency_data/live';
    private const LOOKUP_TIMEOUT = 5;

    private const RATES_KEY = 'usd_exchange_rates';
    private const LAST_KNOWN_RATES_KEY = 'last_known_usd_exchange_rates';

    private const KEEP_RATES_FOR = 4 * 60 * 60;
    private const RETRY_AFTER = 10 * 60;

    /**
     * Rupees for one US dollar, or null when the portal knows no rate.
     */
    public function getCurrentRatesInINR(): ?float
    {
        $rates = $this->getAllCurrentRatesInINR();

        return isset($rates['USDINR']) ? round($rates['USDINR'], 2) : null;
    }

    /**
     * Rates for one US dollar, for example ['USDINR' => 84.5, 'USDEUR' => 0.92].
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

        $rates = $this->lookUpRates();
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

    private function lookUpRates(): ?array
    {
        $key = config('services.currencylayer.access_key');

        try {
            $response = Http::withHeaders(['apikey' => $key])
                ->timeout(self::LOOKUP_TIMEOUT)
                ->get(self::LOOKUP_URL, ['access_key' => $key]);
        } catch (ConnectionException $exception) {
            // The original message holds the URL with the key, so it is not passed on.
            $this->reportFailure('no answer');

            return null;
        }

        $quotes = $response->json('quotes');
        if ($response->failed() || ! is_array($quotes) || empty($quotes['USDINR'])) {
            $this->reportFailure('HTTP ' . $response->status() . ', error code ' . ($response->json('error.code') ?? 'none'));

            return null;
        }

        return $quotes;
    }

    private function reportFailure(string $reason): void
    {
        report(new RuntimeException("Exchange rate lookup failed ({$reason}). The portal uses the last known or default rate."));
    }
}
