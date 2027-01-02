<?php

namespace Modules\Invoice\Tests\Feature;

use App\Services\Pdf\PdfDocument;
use App\Services\PdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\Country;
use Modules\Invoice\Contracts\InvoiceServiceContract;
use Modules\Invoice\Entities\Invoice;
use Modules\Project\Entities\Project;
use Modules\Project\Entities\ProjectTeamMember;
use Modules\Project\Entities\ProjectTeamMemberEffort;
use Modules\User\Entities\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2027-01-20 12:00', config('constants.timezone.indian')));
        Storage::fake('local');
        Mail::fake();
        // With no key, the portal uses the default rate and does not call the currency service.
        config(['services.currencylayer.access_key' => null, 'services.currencylayer.default_rate' => 80]);

        $user = User::factory()->create();
        foreach (['finance_invoices.view', 'finance_invoices.create'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $this->be($user);
    }

    #[DataProvider('countries')]
    public function test_an_invoice_can_run_over_more_than_one_page(string $initials, string $currency, string $symbol)
    {
        $client = $this->client('Acme', ['name' => $initials, 'initials' => $initials, 'currency' => $currency, 'currency_symbol' => $symbol]);

        $this->projectWithHours($client, 'client');
        $this->assertSame(1, $this->pagesInPreview(['client_id' => $client->id]));

        for ($i = 0; $i < 14; $i++) {
            $this->projectWithHours($client, 'client');
        }
        $this->assertSame(2, $this->pagesInPreview(['client_id' => $client->id]));
    }

    public static function countries(): array
    {
        return [
            'client in India' => ['IN', 'INR', '₹'],
            'client outside India' => ['US', 'USD', '$'],
        ];
    }

    #[DataProvider('terms')]
    public function test_the_term_matches_the_dates_of_the_invoice(int $billingDate, ?string $start, ?string $end, string $term)
    {
        $client = $this->client('Acme', $this->india(), $billingDate);

        $data = app(InvoiceServiceContract::class)->getInvoiceData([
            'client_id' => $client->id,
            'term' => '2026-12',
            'sent_on' => today(),
            'period_start_date' => $start,
            'period_end_date' => $end,
        ]);

        $this->assertSame($term, $data['termText']);
    }

    public static function terms(): array
    {
        return [
            'last month, when no dates are given' => [1, null, null, 'December'],
            'last billing period, when no dates are given' => [15, null, null, 'Dec 2026 - Jan 2027'],
            'dates in this year' => [1, '2027-01-15', '2027-02-15', 'Jan 2027 - Feb 2027'],
            'dates in one month' => [1, '2022-06-01', '2022-06-30', 'June'],
            'the same month in two years' => [1, '2025-01-01', '2026-01-31', 'Jan 2025 - Jan 2026'],
        ];
    }

    public function test_the_term_is_last_month_on_the_31st()
    {
        $this->travelTo(Carbon::parse('2027-03-31 12:00', config('constants.timezone.indian')));
        $client = $this->client('Acme', $this->india());
        $service = $this->spy(PdfService::class);
        $service->shouldReceive('loadView')->andReturn(new PdfDocument('<p>Invoice</p>', config('pdf.default')));

        $this->post(route('invoice.generate-invoice'), ['client_id' => $client->id])->assertOk();

        $service->shouldHaveReceived('loadView')->withArgs(fn ($view, $data) => $data['termText'] === 'February');
    }

    #[DataProvider('billingLevels')]
    public function test_a_client_with_no_address_gets_a_message_and_no_invoice(string $billingLevel)
    {
        $client = $this->client('Acme');
        $project = $this->projectWithHours($client, $billingLevel);
        $target = $billingLevel == 'client' ? ['client_id' => $client->id] : ['project_id' => $project->id];
        $upload = [
            'client_id' => $client->id, 'project_id' => $project->id, 'billing_level' => $billingLevel, 'status' => 'sent',
            'currency' => 'INR', 'amount' => '1000', 'sent_on' => '2027-01-20', 'due_on' => '2027-01-26',
            'invoice_file' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.4'),
        ];
        $requests = [
            [route('invoice.index', ['invoice_status' => 'ready']), route('invoice.generate-invoice'), $target],
            [route('invoice.index', ['invoice_status' => 'ready']), route('invoice.send-invoice-mail'), $target + ['term' => '2026-12']],
            [route('invoice.create'), route('invoice.store'), $upload],
        ];

        foreach ($requests as [$page, $url, $data]) {
            $this->followingRedirects()->from($page)->post($url, $data)
                ->assertOk()
                ->assertSee('Add an address with a country for Acme before you make an invoice.');
        }

        $this->assertSame(0, Invoice::count());
        Mail::assertNothingQueued();
    }

    #[DataProvider('billingLevels')]
    public function test_the_ready_list_opens_when_a_client_has_no_address(string $billingLevel)
    {
        $acme = $this->projectWithHours($this->client('Acme'), $billingLevel);
        $zenith = $this->projectWithHours($this->client('Zenith', $this->india()), $billingLevel);
        $names = $billingLevel == 'client' ? ['Acme Projects', 'Zenith Projects'] : [$acme->name, $zenith->name];

        $this->get(route('invoice.index', ['invoice_status' => 'ready']))
            ->assertOk()
            ->assertSeeInOrder([$names[0], 'No address with a country', $names[1], '472']);
    }

    public static function billingLevels(): array
    {
        return ['client level' => ['client'], 'project level' => ['project']];
    }

    private function india(): array
    {
        return ['name' => 'India', 'initials' => 'IN', 'currency' => 'INR', 'currency_symbol' => '₹'];
    }

    private function client(string $name, ?array $country = null, int $billingDate = 1): Client
    {
        $client = Client::factory()->create(['name' => $name, 'client_id' => 12, 'status' => 'active', 'is_billable' => true]);
        $client->billingDetails()->create(['service_rates' => 50, 'service_rate_term' => 'per_hour', 'billing_date' => $billingDate]);
        if ($country) {
            $client->addresses()->create(['country_id' => Country::create($country)->id, 'address' => '12 Main Road']);
        }

        return $client;
    }

    /** A project with 8 hours of work in December 2026. */
    private function projectWithHours(Client $client, string $billingLevel): Project
    {
        $project = Project::factory()->create(['client_id' => $client->id, 'client_project_id' => '003', 'name' => 'Website ' . uniqid()]);
        $project->meta()->create(['key' => 'billing_level', 'value' => $billingLevel]);
        $member = ProjectTeamMember::factory()->create(['project_id' => $project->id]);
        ProjectTeamMemberEffort::factory()->create(['project_team_member_id' => $member->id, 'actual_effort' => 8, 'added_on' => '2026-12-10']);

        return $project;
    }

    private function pagesInPreview(array $target): int
    {
        $response = $this->post(route('invoice.generate-invoice'), $target)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        return preg_match_all('~/Type /Page\b~', $response->getContent());
    }
}
