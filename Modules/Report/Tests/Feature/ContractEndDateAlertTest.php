<?php

namespace Modules\Report\Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Client\Entities\Client;
use Modules\Project\Entities\Project;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContractEndDateAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-15 15:00:00');
        Setting::create(['module' => 'report', 'setting_key' => 'contract_end_date_threshold', 'setting_value' => '30']);
        Role::findOrCreate('super-admin');
        $this->signIn('super-admin');
    }

    public function test_a_contract_that_ends_soon_shows_the_days_left()
    {
        $this->createProjectEndingOn('2027-01-25');

        $this->get(route('report.project.contracts.index'))
            ->assertOk()
            ->assertSee('25 Jan 2027')
            ->assertSee('This is about to expire in 9 days');
    }

    public function test_a_contract_that_ends_much_later_shows_no_alert()
    {
        $this->createProjectEndingOn('2027-12-31');

        $this->get(route('report.project.contracts.index'))
            ->assertOk()
            ->assertSee('31 Dec 2027')
            ->assertDontSee('This is about to expire');
    }

    private function createProjectEndingOn($endDate)
    {
        $client = Client::factory()->create(['is_billable' => 1]);
        Project::factory()->create(['client_id' => $client->id, 'end_date' => $endDate]);
    }
}
