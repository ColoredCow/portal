<?php

namespace Modules\Invoice\Tests\Feature;

use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\ClientAddress;
use Modules\Invoice\Entities\Invoice;
use Modules\User\Entities\User;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InvoiceEditPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        Http::preventStrayRequests();
        config([
            'services.currencylayer.access_key' => null,
            'services.currencylayer.default_rate' => null,
        ]);

        $this->signInWith(['finance_invoices.update', 'finance_invoices.delete']);
    }

    #[Test]
    public function it_links_to_the_invoice_file()
    {
        $invoice = $this->createInvoice(['file_path' => 'invoice/2026/12/december.pdf']);

        $this->get(route('invoice.edit', $invoice))
            ->assertSuccessful()
            ->assertSee('View invoice PDF')
            ->assertSee(route('invoice.get-file', [$invoice->id, 'december.pdf']));
    }

    #[Test]
    public function it_opens_an_invoice_that_has_no_file()
    {
        $invoice = $this->createInvoice(['file_path' => null]);

        $this->get(route('invoice.edit', $invoice))
            ->assertSuccessful()
            ->assertSee('Invoice Information')
            ->assertDontSee('View invoice PDF');
    }

    #[Test]
    public function it_opens_an_invoice_whose_client_has_no_address()
    {
        $invoice = $this->createInvoice(['file_path' => 'invoice/2026/12/december.pdf']);
        ClientAddress::where('client_id', $invoice->client_id)->delete();

        $this->get(route('invoice.edit', $invoice))
            ->assertSuccessful()
            ->assertSee('Invoice Information');
    }

    #[Test]
    public function it_shows_the_delete_button_to_a_user_who_may_delete()
    {
        $invoice = $this->createInvoice(['file_path' => 'invoice/2026/12/december.pdf']);

        $this->get(route('invoice.edit', $invoice))
            ->assertSuccessful()
            ->assertSee('@click="deleteInvoice()"', false);
    }

    #[Test]
    public function it_opens_without_the_delete_button_for_a_user_who_may_not_delete()
    {
        $this->signInWith(['finance_invoices.update']);
        $invoice = $this->createInvoice(['file_path' => 'invoice/2026/12/december.pdf']);

        $this->get(route('invoice.edit', $invoice))
            ->assertSuccessful()
            ->assertSee('Invoice Information')
            ->assertSee('<button type="submit" class="btn btn-primary mr-4">Save</button>', false)
            ->assertDontSee('@click="deleteInvoice()"', false);
    }

    #[Test]
    public function it_refuses_to_delete_for_a_user_who_may_not_delete()
    {
        $this->signInWith(['finance_invoices.update']);
        $invoice = $this->createInvoice(['file_path' => 'invoice/2026/12/december.pdf']);

        $this->delete(route('invoice.delete', $invoice))->assertForbidden();

        $this->assertNotSoftDeleted($invoice);
    }

    private function signInWith(array $permissions): void
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->be($user);
    }

    private function createInvoice(array $attributes): Invoice
    {
        $country = Country::forceCreate(['name' => 'India', 'initials' => 'IN', 'currency' => 'INR', 'currency_symbol' => '₹']);
        $client = Client::factory()->create(['status' => 'active', 'is_billable' => true]);
        ClientAddress::create(['client_id' => $client->id, 'country_id' => $country->id]);

        return Invoice::create(array_merge([
            'client_id' => $client->id,
            'billing_level' => 'client',
            'status' => 'sent',
            'currency' => 'INR',
            'amount' => 1000,
            'gst' => 180,
            'sent_on' => '2026-12-01',
            'due_on' => '2026-12-07',
            'receivable_date' => '2026-12-07',
        ], $attributes));
    }
}
