<?php

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\Country;
use Modules\Invoice\Emails\SendInvoiceMail;
use Modules\Invoice\Emails\SendPendingInvoiceMail;
use Modules\Invoice\Entities\Invoice;
use Modules\Project\Entities\Project;
use Modules\User\Entities\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InvoiceFileTest extends TestCase
{
    use RefreshDatabase;

    private $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        // With no key, the portal uses the default rate and does not call the currency service.
        config(['services.currencylayer.access_key' => null, 'services.currencylayer.default_rate' => 80]);

        $client = Client::factory()->create(['client_id' => 12]);
        $country = Country::create(['name' => 'India', 'initials' => 'IN', 'currency' => 'INR']);
        $client->addresses()->create(['country_id' => $country->id]);
        $this->project = Project::factory()->create(['client_id' => $client->id, 'client_project_id' => '003']);

        foreach (['finance_invoices.view', 'finance_invoices.create', 'finance_invoices.update'] as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $this->signInWith(['finance_invoices.view', 'finance_invoices.create', 'finance_invoices.update']);
    }

    #[DataProvider('savedPaths')]
    public function test_an_edit_keeps_the_saved_file(string $path)
    {
        $invoice = $this->savedInvoice($path);

        $this->get(route('invoice.edit', $invoice))->assertOk();
        $this->post(route('invoice.update', $invoice), $this->editForm(['status' => 'paid', 'amount_paid' => '1000', 'payment_at' => '2026-12-30']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('invoice.index'));

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame($path, $invoice->fresh()->file_path);
        $this->assertSame('saved invoice', $this->openFile($invoice));
    }

    public static function savedPaths(): array
    {
        return [
            'made by the portal' => ['/invoice/2026/11/IN0120030011126.pdf'],
            'uploaded by staff' => ['invoice/2024/04/Acme Invoice (April) #2.pdf'],
            'uploaded with a generated name' => ['invoice/2027/01/invoice-s37x36AVNntKV7hsljeU.pdf'],
            'moved from the older module' => ['2019/05/invoice.pdf'],
        ];
    }

    public function test_an_edit_ignores_a_file_path_in_the_request()
    {
        Storage::disk('local')->put('invoice/2024/04/other.pdf', 'other file');
        $invoice = $this->savedInvoice('invoice/2024/04/april.pdf');

        foreach (['invoice/2024/04/other.pdf', ''] as $path) {
            $this->post(route('invoice.update', $invoice), $this->editForm(['file_path' => $path, 'comments' => 'Edited']))
                ->assertSessionHasNoErrors();

            $this->assertSame('Edited', $invoice->fresh()->comments);
            $this->assertSame('invoice/2024/04/april.pdf', $invoice->fresh()->file_path);
        }
    }

    public function test_an_edit_can_replace_the_file()
    {
        $invoice = $this->savedInvoice('invoice/2024/04/april.pdf');

        $this->post(route('invoice.update', $invoice), $this->invoice(['invoice_file' => $this->pdf('new'), 'file_path' => 'invoice/2024/04/april.pdf']))
            ->assertSessionHasNoErrors();

        $this->assertSame('%PDF-1.4 new', $this->openFile($invoice));
        $this->assertSame('saved invoice', Storage::disk('local')->get('invoice/2024/04/april.pdf'));
    }

    public function test_a_new_invoice_ignores_a_file_path_in_the_request()
    {
        $this->post(route('invoice.store'), $this->invoice(['invoice_file' => $this->pdf('new'), 'file_path' => 'invoice/2024/04/other.pdf']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('invoice.index'));

        $this->assertSame('%PDF-1.4 new', $this->openFile(Invoice::first()));
    }

    public function test_the_file_needs_the_same_permission_as_the_invoice_list()
    {
        $invoice = $this->savedInvoice('invoice/2024/04/april.pdf');

        $this->signInWith(['finance_invoices.view']);
        $this->get(route('invoice.index'))->assertOk();
        $this->assertSame('saved invoice', $this->openFile($invoice));

        $this->signInWith([]);
        $this->get(route('invoice.index'))->assertForbidden();
        $this->get(route('invoice.get-file', [$invoice->id, 'file']))->assertForbidden();
    }

    public function test_sending_and_previewing_need_the_same_permission_as_the_invoice_list()
    {
        Mail::fake();
        $invoice = $this->savedInvoice('invoice/2024/04/april.pdf');
        $reminder = ['invoice_id' => $invoice->id, 'to' => 'client@example.com', 'email_subject' => 'Reminder', 'email_body' => 'Hello'];

        $this->signInWith([]);
        $this->post(route('invoice.reminder.email'), $reminder)->assertForbidden();
        $this->post(route('invoice.payment-received.email'), $reminder)->assertForbidden();
        $this->post(route('invoice.send-invoice-mail'), ['project_id' => $this->project->id, 'term' => '2026-11'])->assertForbidden();
        $this->post(route('invoice.generate-invoice'), ['project_id' => $this->project->id])->assertForbidden();
        Mail::assertNothingQueued();

        $this->signInWith(['finance_invoices.view']);
        $this->post(route('invoice.reminder.email'), $reminder)->assertSessionHasNoErrors()->assertRedirect();
        Mail::assertQueued(SendPendingInvoiceMail::class, 1);
    }

    public function test_emails_attach_the_file_under_the_invoice_number()
    {
        $invoice = $this->savedInvoice('invoice/2027/01/invoice-s37x36AVNntKV7hsljeU.pdf', 'IN0120030010127');

        $this->assertSame(['IN0120030010127.pdf', 'IN0120030010127.pdf'], $this->attachmentNames($invoice));
    }

    public function test_emails_keep_the_file_name_of_an_old_invoice_with_no_number()
    {
        $invoice = $this->savedInvoice('invoice/2021/04/Acme April.pdf');

        $this->assertSame('NA', $invoice->invoice_number);
        $this->assertSame(['Acme April.pdf', 'Acme April.pdf'], $this->attachmentNames($invoice));
    }

    private function signInWith(array $permissions): void
    {
        $this->be(User::factory()->create()->givePermissionTo($permissions));
    }

    private function openFile(Invoice $invoice): string
    {
        return $this->get(route('invoice.get-file', [$invoice->id, 'file']))->assertOk()->streamedContent();
    }

    private function attachmentNames(Invoice $invoice): array
    {
        $email = [
            'subject' => 'Invoice', 'body' => 'Hello', 'cc' => [], 'bcc' => [],
            'to' => 'client@example.com', 'to_name' => 'Client', 'from' => 'finance@example.com', 'from_name' => 'Finance',
        ];
        $mails = [new SendInvoiceMail($invoice, $invoice->invoice_number, $email), new SendPendingInvoiceMail($invoice, $email)];

        return array_map(function ($mail) {
            return $mail->build()->attachments[0]['options']['as'];
        }, $mails);
    }

    private function savedInvoice(string $path, string $number = 'NA'): Invoice
    {
        Storage::disk('local')->put($path, 'saved invoice');
        $invoice = Invoice::create($this->invoice(['receivable_date' => '2026-12-26']));
        $invoice->update(['file_path' => $path, 'invoice_number' => $number]);

        return $invoice->fresh();
    }

    private function pdf(string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4 {$text}");
    }

    /** The fields the edit page sends. It has no field for the file path. */
    private function editForm(array $data): array
    {
        return $data + [
            'status' => 'sent', 'receivable_date' => '2026-12-26', 'amount_paid' => '', 'currency_transaction_charge' => 'INR',
            'payment_at' => '', 'tds' => '', 'tds_percentage' => '', 'bank_charges' => '', 'conversion_rate' => '',
            'conversion_rate_diff' => '', 'comments' => '',
        ];
    }

    private function invoice(array $data): array
    {
        return $data + [
            'client_id' => $this->project->client_id,
            'project_id' => $this->project->id,
            'billing_level' => 'project',
            'status' => 'sent',
            'currency' => 'INR',
            'amount' => '1000',
            'sent_on' => '2026-12-20',
            'due_on' => '2026-12-26',
        ];
    }
}
