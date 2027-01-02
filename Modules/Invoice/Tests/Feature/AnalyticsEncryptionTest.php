<?php

namespace Modules\Invoice\Tests\Feature;

use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\ClientAddress;
use Modules\HR\Entities\Employee;
use Modules\Invoice\Entities\EmployeeLoan;
use Modules\Invoice\Entities\EmployeeLoanAnalyticsEncryptedData;
use Modules\Invoice\Entities\Invoice;
use Modules\Invoice\Entities\InvoicesAnalyticsEncryptedData;
use Modules\Invoice\Entities\LoanInstallment;
use Modules\Invoice\Entities\LoanInstallmentAnalyticsData;
use Tests\TestCase;

class AnalyticsEncryptionTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'analytics-test-key';

    // What MySQL stores for each value with the key above. The analytics reports read these.
    private const ENCRYPTED = [
        '1000' => 'JF2FTrTb8ddIW4YXvIyYWQ==',
        '180.5' => 'bVBu0ISLKuR/L7GdqY+HGA==',
        '' => 'pH7m6j+j5ChtgRvvhrms8Q==',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.mysql.encryption_key' => self::KEY]);
    }

    public function test_it_stores_the_same_encrypted_value_for_normal_invoice_amounts()
    {
        $row = $this->analyticsFor($this->createInvoice(['amount' => 1000, 'gst' => 180.5]));

        $this->assertSame(self::ENCRYPTED['1000'], $row->amount);
        $this->assertSame(self::ENCRYPTED['180.5'], $row->gst);
    }

    public function test_it_stores_an_encrypted_empty_text_for_missing_invoice_amounts()
    {
        $row = $this->analyticsFor($this->createInvoice(['bank_charges' => null, 'tds' => '']));

        $this->assertSame(self::ENCRYPTED[''], $row->bank_charges);
        $this->assertSame(self::ENCRYPTED[''], $row->tds);
    }

    public function test_it_keeps_an_apostrophe_when_an_invoice_is_created()
    {
        $row = $this->analyticsFor($this->createInvoice(['amount' => "1'000", 'bank_charges' => "2'5\\0"]));

        $this->assertSame("1'000", $this->decrypt($row->amount));
        $this->assertSame("2'5\\0", $this->decrypt($row->bank_charges));
    }

    public function test_it_keeps_an_apostrophe_when_an_invoice_is_updated()
    {
        $invoice = $this->createInvoice(['amount' => 1000]);

        $invoice->update(['amount' => "1'000", 'bank_charges' => "2'5\\0"]);

        $row = $this->analyticsFor($invoice);
        $this->assertSame("1'000", $this->decrypt($row->amount));
        $this->assertSame("2'5\\0", $this->decrypt($row->bank_charges));
    }

    public function test_it_accepts_an_encryption_key_with_an_apostrophe()
    {
        config(['database.connections.mysql.encryption_key' => "analytics'key"]);

        $row = $this->analyticsFor($this->createInvoice(['amount' => 1000]));

        $this->assertSame('1000', $this->decrypt($row->amount, "analytics'key"));
    }

    public function test_it_stores_the_same_encrypted_value_for_normal_loan_amounts()
    {
        $row = $this->loanAnalyticsFor($this->createLoan(['total_amount' => 1000, 'monthly_deduction' => '180.5']));

        $this->assertSame(self::ENCRYPTED['1000'], $row->total_amount);
        $this->assertSame(self::ENCRYPTED['180.5'], $row->monthly_deduction);
    }

    public function test_it_keeps_an_apostrophe_in_loan_amounts()
    {
        $loan = $this->createLoan(['total_amount' => "1'000"]);
        $this->assertSame("1'000", $this->decrypt($this->loanAnalyticsFor($loan)->total_amount));

        $loan->update(['monthly_deduction' => "1'00"]);
        $this->assertSame("1'00", $this->decrypt($this->loanAnalyticsFor($loan)->monthly_deduction));
    }

    public function test_it_stores_the_same_encrypted_value_for_a_normal_installment()
    {
        $row = $this->installmentAnalyticsFor($this->createInstallment(['installment_amount' => 1000]));

        $this->assertSame(self::ENCRYPTED['1000'], $row->installment_amount);
        $this->assertNotNull($row->remaining_amount);
    }

    public function test_it_keeps_an_apostrophe_in_installment_amounts()
    {
        $installment = $this->createInstallment(['installment_amount' => "1'000"]);
        $this->assertSame("1'000", $this->decrypt($this->installmentAnalyticsFor($installment)->installment_amount));

        $installment->update(['installment_amount' => "2'000"]);
        $this->assertSame("2'000", $this->decrypt($this->installmentAnalyticsFor($installment)->installment_amount));
    }

    private function decrypt(string $stored, string $key = self::KEY): string
    {
        return DB::selectOne('SELECT AES_DECRYPT(FROM_BASE64(?), ?) AS value', [$stored, $key])->value;
    }

    private function analyticsFor(Invoice $invoice): InvoicesAnalyticsEncryptedData
    {
        return InvoicesAnalyticsEncryptedData::where('invoice_id', $invoice->id)->sole();
    }

    private function loanAnalyticsFor(EmployeeLoan $loan): EmployeeLoanAnalyticsEncryptedData
    {
        return EmployeeLoanAnalyticsEncryptedData::where('loan_id', $loan->id)->sole();
    }

    private function installmentAnalyticsFor(LoanInstallment $installment): LoanInstallmentAnalyticsData
    {
        return LoanInstallmentAnalyticsData::where('loan_installment_id', $installment->id)->sole();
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
            'sent_on' => '2026-12-01',
            'due_on' => '2026-12-07',
            'receivable_date' => '2026-12-07',
        ], $attributes));
    }

    private function createLoan(array $attributes = []): EmployeeLoan
    {
        return EmployeeLoan::create(array_merge([
            'employee_id' => Employee::factory()->create()->id,
            'total_amount' => 1000,
            'monthly_deduction' => 100,
            'start_date' => '2026-12-01',
            'end_date' => '2027-09-30',
        ], $attributes));
    }

    private function createInstallment(array $attributes): LoanInstallment
    {
        return LoanInstallment::create(array_merge([
            'loan_id' => $this->createLoan()->id,
            'installment_amount' => 100,
            'remaining_amount' => 900,
            'installment_date' => '2026-12-31',
        ], $attributes));
    }
}
