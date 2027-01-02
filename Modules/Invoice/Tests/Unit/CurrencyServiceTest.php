<?php

namespace Modules\Invoice\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Invoice\Services\CurrencyService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

class CurrencyServiceTest extends TestCase
{
    private const EURO_RATES = ['USD' => 1.25, 'INR' => 100, 'CHF' => 0.95];
    private const DOLLAR_RATES = ['USDINR' => 80.0, 'USDEUR' => 0.8, 'USDCHF' => 0.76];
    private const DEFAULT_RATES = ['USDINR' => 80.13];

    private $lookups = [];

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

    public function test_it_works_out_the_dollar_rates_from_the_euro_rates()
    {
        $service = $this->serviceWithAnswers($this->rates());

        $this->assertSame(self::DOLLAR_RATES, $service->getAllCurrentRatesInINR());
        $this->assertSame([], $this->reported);
    }

    public function test_it_rounds_the_rupee_rate_to_two_decimals()
    {
        $service = $this->serviceWithAnswers($this->rates(['USD' => 1.054497, 'INR' => 98.715618, 'CHF' => 0.921731]));

        $this->assertSame(93.61, $service->getCurrentRatesInINR());
    }

    public function test_it_keeps_six_decimals_because_invoices_store_the_dollar_rate()
    {
        $service = $this->serviceWithAnswers($this->rates(['USD' => 1.054497, 'INR' => 98.715618, 'CHF' => 0.921731]));

        $this->assertSame(
            ['USDINR' => 93.613939, 'USDEUR' => 0.948319, 'USDCHF' => 0.874095],
            $service->getAllCurrentRatesInINR()
        );
    }

    public function test_it_asks_the_exchange_rate_api_for_the_currencies_the_portal_uses()
    {
        $this->serviceWithAnswers($this->rates())->getAllCurrentRatesInINR();

        $uri = $this->lookups[0]['request']->getUri();
        parse_str($uri->getQuery(), $query);

        $this->assertSame('https://api.apilayer.net/exchangerate/latest', (string) $uri->withQuery(''));
        $this->assertSame(['access_key' => 'secret-test-key', 'symbols' => 'USD,INR,CHF'], $query);
    }

    public function test_it_looks_up_the_rates_once_every_four_hours()
    {
        $service = $this->serviceWithAnswers($this->rates(), $this->rates());

        $service->getCurrentRatesInINR();
        $service->getAllCurrentRatesInINR();
        $this->assertCount(1, $this->lookups);

        $this->travel(241)->minutes();
        $service->getCurrentRatesInINR();
        $this->assertCount(2, $this->lookups);
    }

    public function test_it_uses_the_last_known_rates_when_the_lookup_fails()
    {
        $service = $this->serviceWithAnswers($this->rates(), $this->answer(429, []));
        $service->getAllCurrentRatesInINR();

        $this->travel(5)->hours();

        $this->assertSame(self::DOLLAR_RATES, $service->getAllCurrentRatesInINR());
        $this->assertSame(80.0, $service->getCurrentRatesInINR());
        $this->assertCount(2, $this->lookups);
    }

    #[DataProvider('failedAnswers')]
    public function test_it_uses_the_default_rate_and_reports_a_failed_lookup_without_the_key(int $status, $body, string $reason)
    {
        $service = $this->serviceWithAnswers($this->answer($status, $body));

        $this->assertSame(self::DEFAULT_RATES, $service->getAllCurrentRatesInINR());
        $this->assertSame(80.13, $service->getCurrentRatesInINR());
        $this->assertFailureReported($reason);
    }

    public static function failedAnswers()
    {
        return [
            'key refused' => [401, ['success' => false, 'error' => ['code' => 101]], 'HTTP 401, error code 101'],
            'refused with status 200' => [200, ['success' => false, 'error' => ['code' => 302]], 'HTTP 200, error code 302'],
            'monthly limit reached' => [429, ['message' => 'You have exceeded your monthly limit.'], 'HTTP 429, error code none'],
            'a currency is missing' => [200, ['success' => true, 'rates' => ['USD' => 1.25, 'INR' => 100]], 'HTTP 200, error code none'],
            'a rate is zero' => [200, ['success' => true, 'rates' => ['USD' => 0, 'INR' => 100, 'CHF' => 0.95]], 'HTTP 200, error code none'],
            'a rate is not a number' => [200, ['success' => true, 'rates' => ['USD' => 1.25, 'INR' => 'n/a', 'CHF' => 0.95]], 'HTTP 200, error code none'],
            'the answer is only text' => [200, 'Bad gateway', 'HTTP 200, error code none'],
        ];
    }

    public function test_it_uses_the_default_rate_and_reports_a_missing_answer_without_the_key()
    {
        $url = 'https://api.apilayer.net/exchangerate/latest?access_key=secret-test-key';
        $service = $this->serviceWithAnswers(new ConnectException("cURL error 28 for {$url}", new Request('GET', $url)));

        $this->assertSame(self::DEFAULT_RATES, $service->getAllCurrentRatesInINR());
        $this->assertFailureReported('no answer');
    }

    public function test_it_returns_no_rate_when_none_is_known()
    {
        config(['services.currencylayer.default_rate' => '']);
        $service = $this->serviceWithAnswers($this->answer(500, []));

        $this->assertSame([], $service->getAllCurrentRatesInINR());
        $this->assertNull($service->getCurrentRatesInINR());
    }

    public function test_it_waits_ten_minutes_before_it_asks_again_after_a_failure()
    {
        $service = $this->serviceWithAnswers($this->answer(500, []), $this->rates());

        $service->getAllCurrentRatesInINR();
        $service->getAllCurrentRatesInINR();
        $this->assertCount(1, $this->lookups);

        $this->travel(11)->minutes();

        $this->assertSame(self::DOLLAR_RATES, $service->getAllCurrentRatesInINR());
        $this->assertCount(2, $this->lookups);
    }

    /**
     * Sentry records the full URL of every request made with the Http helper, and this URL holds the key.
     */
    public function test_it_does_not_use_the_http_helper()
    {
        Http::fake(['*' => Http::response(['success' => true, 'rates' => self::EURO_RATES])]);

        $this->serviceWithAnswers($this->rates())->getAllCurrentRatesInINR();

        Http::assertNothingSent();
    }

    public function test_it_uses_the_default_rate_when_no_key_is_set()
    {
        config(['services.currencylayer.access_key' => null]);
        $service = $this->serviceWithAnswers();

        $this->assertSame(80.13, $service->getCurrentRatesInINR());
        $this->assertSame(self::DEFAULT_RATES, $service->getAllCurrentRatesInINR());
        $this->assertCount(0, $this->lookups);
        $this->assertSame([], $this->reported);
    }

    private function serviceWithAnswers(...$answers): CurrencyService
    {
        $handler = HandlerStack::create(new MockHandler($answers));
        $handler->push(Middleware::history($this->lookups));

        return new CurrencyService(new Client(['handler' => $handler]));
    }

    private function rates(array $rates = self::EURO_RATES): Response
    {
        return $this->answer(200, ['success' => true, 'base' => 'EUR', 'rates' => $rates]);
    }

    private function answer(int $status, $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    private function assertFailureReported(string $reason): void
    {
        $this->assertCount(1, $this->reported);
        $this->assertStringContainsString($reason, $this->reported[0]->getMessage());
        $this->assertStringNotContainsString('secret-test-key', (string) $this->reported[0]);
    }
}
