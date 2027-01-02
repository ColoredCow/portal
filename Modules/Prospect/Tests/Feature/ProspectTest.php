<?php

namespace Modules\Prospect\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProspectTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_redirects_guests_to_login()
    {
        $this->get(route('prospect.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function it_shows_the_prospect_list_to_people_with_the_permission()
    {
        $this->signInWithPermissions(['prospect.view']);

        $this->get(route('prospect.index'))->assertSuccessful();
    }

    #[Test]
    public function it_creates_a_new_prospect_and_redirects_to_the_index()
    {
        $this->signInWithPermissions(['prospect.create']);
        $user = auth()->user();

        $this->post(route('prospect.store'), [
            'poc_user_id' => $user->id,
            'customer_type' => 'new',
            'org_name' => 'Acme Corp',
        ])->assertRedirect(route('prospect.index'));

        $this->assertDatabaseHas('prospects', [
            'organization_name' => 'Acme Corp',
            'poc_user_id' => $user->id,
        ]);
    }
}
