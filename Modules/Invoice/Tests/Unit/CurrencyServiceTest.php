<?php

namespace Modules\Invoice\Tests\Unit;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use LogicException;
use Modules\Invoice\Services\CurrencyService;
use Tests\TestCase;
use Throwable;

class CurrencyServiceTest extends TestCase
{
    private const QUOTES = ['USDINR' => 84.5678, 'USDEUR' => 0.92, 'USDCHF' => 0.88];

    private $reported = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->mock(ExceptionHandler::class)->shouldReceive('report')->andReturnUsing(function (Throwable $exception) {
            $this->reported[] = $exception;
        });
        config([
            'services.currencylayer.access_key' => 'secret-test-key',
            'services.currencylayer.default_rate' => '80.129',
        ]);
    }

    public function test_it_returns_the_rates_from_the_lookup()
    {
        $this->fakeLookup(Http::response(['success' => true, 'quotes' => self::QUOTES]));

        $this->assertSame(self::QUOTES, $this->service()->getAllCurrentRatesInINR());
        $this->assertSame(84.57, $this->service()->getCurrentRatesInINR());
        Http::assertSentCount(1);
    }

    public function test_it_uses_the_last_known_rates_when_the_lookup_fails()
    {
        $this->fakeLookup(
            Http::response(['success' => true, 'quotes' => self::QUOTES]),
            Http::response(['message' => 'You have exceeded your monthly API rate limit.'], 429)
        );
        $this->service()->getAllCurrentRatesInINR();

        $this->travel(5)->hours();

        $this->assertSame(self::QUOTES, $this->service()->getAllCurrentRatesInINR());
        $this->assertSame(84.57, $this->service()->getCurrentRatesInINR());
        Http::assertSentCount(2);
    }

    public function test_it_uses_the_default_rate_when_the_service_refuses_the_key()
    {
        $this->fakeLookup(Http::response(['message' => 'Invalid authentication credentials'], 401));

        $this->assertSame(['USDINR' => 80.13], $this->service()->getAllCurrentRatesInINR());
        $this->assertSame(80.13, $this->service()->getCurrentRatesInINR());
    }

    public function test_it_uses_the_default_rate_when_the_service_answers_without_rates()
    {
        $this->fakeLookup(Http::response(['success' => false, 'error' => ['code' => 104]]));

        $this->assertSame(['USDINR' => 80.13], $this->service()->getAllCurrentRatesInINR());
    }

    public function test_it_uses_the_default_rate_when_the_service_does_not_answer()
    {
        $this->fakeLookup(new ConnectionException('Could not resolve host'));

        $this->assertSame(['USDINR' => 80.13], $this->service()->getAllCurrentRatesInINR());
    }

    public function test_it_uses_the_default_rate_when_no_key_is_set()
    {
        config(['services.currencylayer.access_key' => null]);
        $this->fakeLookup();

        $this->assertSame(['USDINR' => 80.13], $this->service()->getAllCurrentRatesInINR());
        $this->assertSame(80.13, $this->service()->getCurrentRatesInINR());
        Http::assertNothingSent();
        $this->assertSame([], $this->reported);
    }

    public function test_it_returns_no_rate_when_none_is_known()
    {
        config(['services.currencylayer.default_rate' => '']);
        $this->fakeLookup(Http::response([], 500));

        $this->assertSame([], $this->service()->getAllCurrentRatesInINR());
        $this->assertNull($this->service()->getCurrentRatesInINR());
    }

    public function test_it_waits_ten_minutes_before_it_asks_again_after_a_failure()
    {
        $this->fakeLookup(
            Http::response([], 500),
            Http::response(['success' => true, 'quotes' => self::QUOTES])
        );

        $this->service()->getAllCurrentRatesInINR();
        $this->service()->getAllCurrentRatesInINR();
        Http::assertSentCount(1);

        $this->travel(11)->minutes();

        $this->assertSame(self::QUOTES, $this->service()->getAllCurrentRatesInINR());
    }

    public function test_it_reports_a_failed_lookup_without_the_key()
    {
        $this->fakeLookup(Http::response(['message' => 'Invalid authentication credentials'], 401));

        $this->service()->getAllCurrentRatesInINR();

        $this->assertCount(1, $this->reported);
        $this->assertStringContainsString('HTTP 401', $this->reported[0]->getMessage());
        $this->assertStringNotContainsString('secret-test-key', (string) $this->reported[0]);
    }

    public function test_it_reports_a_missing_answer_without_the_key()
    {
        $this->fakeLookup(new ConnectionException('cURL error 28 for https://api.apilayer.com/currency_data/live?access_key=secret-test-key'));

        $this->service()->getAllCurrentRatesInINR();

        $this->assertCount(1, $this->reported);
        $this->assertStringContainsString('no answer', $this->reported[0]->getMessage());
        $this->assertStringNotContainsString('secret-test-key', (string) $this->reported[0]);
    }

    private function fakeLookup(...$responses): void
    {
        Http::fake(function () use (&$responses) {
            $response = array_shift($responses) ?? new LogicException('The test did not expect another lookup.');
            if ($response instanceof Throwable) {
                throw $response;
            }

            return $response;
        });
    }

    private function service(): CurrencyService
    {
        return new CurrencyService();
    }
}
