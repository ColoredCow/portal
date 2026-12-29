<?php

namespace Modules\ProjectContract\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\ProjectContract\Entities\Contract;
use Modules\ProjectContract\Entities\Reviewer;
use Modules\User\Entities\User;
use Tests\TestCase;

class ContractAccessTest extends TestCase
{
    use RefreshDatabase;

    private const META = [
        'contract-name', 'contract-date-for-effective', 'contract-date-for-signing', 'contract-date-for-expiry',
        'authority-name', 'phone-number', 'authority-designation', 'authority-email', 'project-summary',
        'project-cost', 'payment-currency', 'payment-methodology', 'source-of-payment', 'gst-number',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_internal_pages_ask_for_a_sign_in()
    {
        $contract = $this->createContract('First');
        $pages = ['', '/viewForm', "/edit/{$contract->id}", "/viewContract/{$contract->id}", "/internal-response/{$contract->id}", "/delete/{$contract->id}"];

        foreach ($pages as $page) {
            $this->assertStringEndsWith('/login', (string) $this->get('/projectcontract' . $page)->headers->get('Location'), $page);
        }

        $this->assertNotNull($contract->fresh());
    }

    public function test_every_contract_route_needs_a_sign_in_or_a_signed_link()
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(function ($route) {
            return Str::is(['projectcontract', 'projectcontract/*'], $route->uri());
        });

        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $this->assertNotEmpty(array_intersect(['auth', 'signed'], $route->gatherMiddleware()), $route->uri());
        }
    }

    public function test_client_actions_refuse_an_unsigned_link()
    {
        $contract = $this->createContract('First');

        $this->get(route('projectcontract.client-response', $contract->id))->assertForbidden();
        $this->get(route('projectcontract.comment-history', 1))->assertForbidden();
        $this->post(route('projectcontract.client-update', $contract->id), $this->updateFor($contract))->assertForbidden();

        $this->assertSame('sent', $contract->fresh()->status);
    }

    public function test_client_can_use_the_review_page_from_the_email()
    {
        $contract = $this->createContract('First');
        $email = $contract->contractReviewers()->first()->email;

        $page = $this->get(URL::signedRoute('review', ['user' => $contract->id, 'email' => $email]))->assertOk();
        $this->get($this->linkIn($page->getContent(), 'client-response'))->assertOk();

        $this->assertSame('finalise-by-client', $contract->fresh()->status);
    }

    public function test_client_can_send_changes_from_the_review_page()
    {
        $contract = $this->createContract('First');
        $email = $contract->contractReviewers()->first()->email;

        $page = $this->get(URL::signedRoute('review', ['user' => $contract->id, 'email' => $email]))->assertOk();
        $this->post($this->linkIn($page->getContent(), 'client-update'), $this->updateFor($contract))->assertOk();

        $this->assertSame('Changed by client', $contract->fresh()->contract_name);
    }

    public function test_client_cannot_change_another_contract()
    {
        $contract = $this->createContract('First');
        $other = $this->createContract('Second');

        $this->post(URL::signedRoute('projectcontract.client-update', ['id' => $contract->id]), $this->updateFor($other));

        $this->assertSame('Second', $other->fresh()->contract_name);
    }

    private function createContract(string $name): Contract
    {
        $contract = Contract::create([
            'user_id' => User::factory()->create()->id,
            'contract_name' => $name,
            'contract_link' => 'https://example.com',
            'status' => 'sent',
        ]);
        foreach (self::META as $key) {
            $contract->contractMeta()->create(['key' => $key, 'value' => 'old', 'group' => 'contract']);
        }
        Reviewer::create(['contract_id' => $contract->id, 'name' => 'Client', 'email' => 'client@example.com', 'status' => 'pending']);

        return $contract;
    }

    private function updateFor(Contract $contract): array
    {
        return [
            'id' => $contract->id,
            'rid' => $contract->contractReviewers()->first()->id,
            'comment' => 'Please change this',
            'client_name' => 'Changed by client',
            'contract_name' => 'new',
            'contract_date_for_effective' => '2026-12-01',
            'contract_date_for_signing' => '2026-12-01',
            'contract_expiry_date' => '2027-12-01',
            'authority_name' => 'new',
            'phonenumber' => '1234567890',
            'designation' => 'new',
            'email' => 'client@example.com',
            'summary' => 'new',
            'cost' => '100',
            'currency' => 'INR',
            'methodology' => 'new',
            'source' => 'new',
            'gst' => 'new',
        ];
    }

    private function linkIn(string $html, string $action): string
    {
        preg_match('#(?:href|action)="([^"]*/projectcontract/' . $action . '[^"]*)"#', $html, $match);

        return html_entity_decode($match[1] ?? '');
    }
}
