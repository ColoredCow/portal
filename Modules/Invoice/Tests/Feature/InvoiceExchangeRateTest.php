<?php

namespace Modules\Invoice\Tests\Feature;

use App\Models\Country;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\ClientAddress;
use Modules\Invoice\Contracts\CurrencyServiceContract;
use Modules\Invoice\Entities\Invoice;
use Modules\Invoice\Services\CurrencyService;
use Modules\User\Entities\User;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InvoiceExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    private const EURO_RATES = ['USD' => 1.25, 'INR' => 105.70975, 'CHF' => 0.95];

    private $lookups = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        Storage::fake();
        config([
            'services.currencylayer.access_key' => 'secret-test-key',
            'services.currencylayer.default_rate' => null,
        ]);

        $user = User::factory()->create();
        foreach (['finance_invoices.view', 'finance_invoices.create', 'finance_invoices.update', 'finance_reports.view'] as $permission) {
            $user->givePermissionTo(Permission::create(['name' => $permission, 'guard_name' => 'web']));
        }
        $this->be($user);
    }

    public function test_it_saves_a_rupee_invoice_without_asking_for_a_rate()
    {
        $this->failLookup();

        $this->post(route('invoice.store'), $this->invoiceData('India', 'INR'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(null);
        $this->assertCount(0, $this->lookups);
    }

    public function test_it_saves_a_dollar_invoice_with_the_rate_of_the_day()
    {
        $this->fakeLookup();

        $this->post(route('invoice.store'), $this->invoiceData('United States', 'USD'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(84.5678);
    }

    public function test_it_saves_a_euro_invoice_with_the_rate_of_the_day()
    {
        $this->fakeLookup();

        $this->post(route('invoice.store'), $this->invoiceData('Germany', 'EUR'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(105.71);
    }

    public function test_it_saves_a_foreign_invoice_without_gst()
    {
        $this->fakeLookup();

        $this->post(route('invoice.store'), ['gst' => null] + $this->invoiceData('United States', 'USD'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(84.5678);
        $this->assertNull(Invoice::first()->gst);
    }

    public function test_it_saves_a_swiss_franc_invoice_with_the_rate_of_the_day()
    {
        $this->fakeLookup();

        $this->post(route('invoice.store'), $this->invoiceData('Switzerland', 'SWI'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(111.27);
    }

    public function test_it_saves_a_dollar_invoice_when_the_lookup_fails()
    {
        config(['services.currencylayer.default_rate' => '80']);
        $this->failLookup();

        $this->post(route('invoice.store'), $this->invoiceData('United States', 'USD'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(80.0);
    }

    public function test_it_saves_a_euro_invoice_without_a_rate_when_only_the_dollar_rate_is_known()
    {
        config(['services.currencylayer.default_rate' => '80']);
        $this->failLookup();

        $this->post(route('invoice.store'), $this->invoiceData('Germany', 'EUR'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(null);
    }

    public function test_it_saves_nothing_when_a_later_step_fails()
    {
        $this->fakeLookup();
        $data = $this->invoiceData('United States', 'USD');
        Storage::shouldReceive('putFileAs')->once()->andThrow(new RuntimeException('The disk is full.'));

        $this->post(route('invoice.store'), $data)->assertStatus(500);

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoices_analytics_encrypted_data', 0);
    }

    public function test_it_opens_the_invoice_pages_when_no_rate_is_known()
    {
        $this->failLookup();
        $this->post(route('invoice.store'), $this->invoiceData('United States', 'USD'));

        $this->get(route('invoice.index', ['invoice_status' => 'sent']))
            ->assertSuccessful()
            ->assertSee('Exchange rate not available')
            ->assertSee('foreign invoices are left out');
        $this->get(route('invoice.edit', Invoice::first()))->assertSuccessful();
    }

    public function test_it_warns_on_the_profit_and_loss_report_when_no_rate_is_known()
    {
        $this->failLookup();

        $this->get(route('reports.finance.profit-and-loss.detailed'))
            ->assertSuccessful()
            ->assertSee('Exchange rate not available');
    }

    private function assertWholeInvoiceSaved(?float $rate): void
    {
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoices_analytics_encrypted_data', 1);

        $invoice = Invoice::first();
        $this->assertNotEmpty($invoice->invoice_number);
        Storage::assertExists($invoice->file_path);
        $this->assertEquals($rate, $invoice->sent_conversion_rate);
    }

    private function fakeLookup(): void
    {
        $this->answerLookupWith(new Response(200, [], json_encode(['success' => true, 'rates' => self::EURO_RATES])));
    }

    private function failLookup(): void
    {
        $this->answerLookupWith(new Response(401, [], json_encode(['success' => false])));
    }

    private function answerLookupWith(Response $answer): void
    {
        $handler = HandlerStack::create(new MockHandler([$answer]));
        $handler->push(Middleware::history($this->lookups));
        $service = new CurrencyService(new HttpClient(['handler' => $handler]));

        $this->app->instance(CurrencyService::class, $service);
        $this->app->instance(CurrencyServiceContract::class, $service);
    }

    private function invoiceData(string $countryName, string $currency): array
    {
        $country = Country::forceCreate(['name' => $countryName, 'currency' => $currency]);
        $client = Client::factory()->create(['status' => 'active', 'is_billable' => true]);
        ClientAddress::create(['client_id' => $client->id, 'country_id' => $country->id]);

        return [
            'client_id' => $client->id,
            'project_id' => null,
            'billing_level' => 'client',
            'status' => 'sent',
            'currency' => $currency,
            'amount' => 1000,
            'gst' => 0,
            'sent_on' => '2026-12-01',
            'due_on' => '2026-12-07',
            'invoice_file' => UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf'),
        ];
    }
}
