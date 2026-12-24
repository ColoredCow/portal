<?php

namespace Modules\Invoice\Tests\Feature;

use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\ClientAddress;
use Modules\Invoice\Entities\Invoice;
use Modules\User\Entities\User;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InvoiceExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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

    #[Test]
    public function it_saves_a_rupee_invoice_without_asking_for_a_rate()
    {
        $this->fakeLookup(Http::response([], 500));

        $this->post(route('invoice.store'), $this->invoiceData('India', 'INR'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(null);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_saves_a_dollar_invoice_with_the_rate_of_the_day()
    {
        $this->fakeLookup(Http::response(['quotes' => ['USDINR' => 84.5678]]));

        $this->post(route('invoice.store'), $this->invoiceData('United States', 'USD'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(84.5678);
    }

    #[Test]
    public function it_saves_a_euro_invoice_with_the_rate_of_the_day()
    {
        $this->fakeLookup(Http::response(['quotes' => ['USDINR' => 84.5678, 'USDEUR' => 0.92]]));

        $this->post(route('invoice.store'), $this->invoiceData('Germany', 'EUR'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(91.92);
    }

    #[Test]
    public function it_saves_a_dollar_invoice_when_the_lookup_fails()
    {
        config(['services.currencylayer.default_rate' => '80']);
        $this->fakeLookup(Http::response(['message' => 'Invalid authentication credentials'], 401));

        $this->post(route('invoice.store'), $this->invoiceData('United States', 'USD'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(80.0);
    }

    #[Test]
    public function it_saves_a_euro_invoice_without_a_rate_when_only_the_dollar_rate_is_known()
    {
        config(['services.currencylayer.default_rate' => '80']);
        $this->fakeLookup(Http::response([], 500));

        $this->post(route('invoice.store'), $this->invoiceData('Germany', 'EUR'))
            ->assertRedirect(route('invoice.index'));

        $this->assertWholeInvoiceSaved(null);
    }

    #[Test]
    public function it_saves_nothing_when_a_later_step_fails()
    {
        $this->fakeLookup(Http::response(['quotes' => ['USDINR' => 84.5678]]));
        $data = $this->invoiceData('United States', 'USD');
        unset($data['invoice_file']);

        $this->post(route('invoice.store'), $data)->assertServerError();

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoices_analytics_encrypted_data', 0);
    }

    #[Test]
    public function it_opens_the_invoice_pages_when_no_rate_is_known()
    {
        $this->fakeLookup(Http::response([], 500));
        $this->post(route('invoice.store'), $this->invoiceData('United States', 'USD'));

        $this->get(route('invoice.index', ['invoice_status' => 'sent']))
            ->assertSuccessful()
            ->assertSee('Exchange rate not available')
            ->assertSee('foreign invoices are left out');
        $this->get(route('invoice.edit', Invoice::first()))->assertSuccessful();
    }

    #[Test]
    public function it_warns_on_the_profit_and_loss_report_when_no_rate_is_known()
    {
        $this->fakeLookup(Http::response([], 500));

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

    private function fakeLookup($response): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.apilayer.com/currency_data/live*' => $response]);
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
