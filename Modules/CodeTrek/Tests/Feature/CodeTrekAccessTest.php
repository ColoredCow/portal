<?php

namespace Modules\CodeTrek\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\CodeTrek\Entities\CodeTrekApplicant;
use Modules\CodeTrek\Entities\CodeTrekApplicantRoundDetail;
use Tests\TestCase;

class CodeTrekAccessTest extends TestCase
{
    use RefreshDatabase;

    private $applicant;
    private $roundDetail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->applicant = CodeTrekApplicant::factory()->create(['first_name' => 'Asha', 'latest_round_name' => 'level-1']);
        $this->roundDetail = CodeTrekApplicantRoundDetail::create([
            'applicant_id' => $this->applicant->id,
            'latest_round_name' => 'level-1',
            'feedback' => 'First feedback',
            'start_date' => today(),
        ]);
    }

    public function test_a_viewer_cannot_add_edit_or_delete_applicants()
    {
        $id = $this->applicant->id;
        $this->signInWithPermissions(['codetrek.view']);

        $this->post('/codetrek', $this->applicantForm())->assertForbidden();
        $this->post('/codetrek/store-feedback')->assertForbidden();
        $this->get("/codetrek/get-codetrek-applicant-feedback/$id")->assertForbidden();
        $this->get("/codetrek/edit/$id")->assertForbidden();
        $this->post("/codetrek/edit/$id", $this->applicantForm())->assertForbidden();
        $this->get("/codetrek/evaluate/$id")->assertForbidden();
        $this->post("/codetrek/action/$id", ['round' => 'level-2'])->assertForbidden();
        $this->post("/codetrek/update-feedback/{$this->roundDetail->id}", ['feedback' => 'Changed'])->assertForbidden();
        $this->post("/codetrek/update-Status/$id", ['action' => 'inactive'])->assertForbidden();
        $this->delete("/codetrek/delete/$id")->assertForbidden();

        $this->assertSame(1, CodeTrekApplicant::count());
        $applicant = $this->applicant->fresh();
        $this->assertSame(['Asha', 'level-1', 'active'], [$applicant->first_name, $applicant->latest_round_name, $applicant->status]);
        $this->assertSame('First feedback', $this->roundDetail->fresh()->feedback);
    }

    public function test_the_other_permissions_do_not_work_without_the_view_permission()
    {
        $id = $this->applicant->id;
        $this->signInWithPermissions(['codetrek_applicant.create', 'codetrek_applicant.update', 'codetrek_applicant.delete']);

        $this->get('/codetrek')->assertForbidden();
        $this->post('/codetrek', $this->applicantForm())->assertForbidden();
        $this->get("/codetrek/edit/$id")->assertForbidden();
        $this->post("/codetrek/update-Status/$id", ['action' => 'inactive'])->assertForbidden();
        $this->delete("/codetrek/delete/$id")->assertForbidden();

        $this->assertSame(1, CodeTrekApplicant::count());
        $this->assertSame('active', $this->applicant->fresh()->status);
    }

    public function test_the_list_opens_for_people_who_can_add_applicants()
    {
        $this->signInWithPermissions(['codetrek.view', 'codetrek_applicant.create']);

        $this->get('/codetrek')->assertOk()->assertSee('Asha');
        $this->get('/codetrek?tab=reports')->assertOk();
        $this->get('/codetrek?status=active&name=Asha&roundSlug=level-1&order=date')->assertOk()->assertSee('Asha');
    }

    public function test_the_search_finds_a_name_with_an_apostrophe()
    {
        CodeTrekApplicant::factory()->create(['first_name' => 'Maya', 'last_name' => "O'Brien", 'latest_round_name' => 'level-1']);
        $this->signInWithPermissions(['codetrek.view']);

        $this->get('/codetrek?' . http_build_query(['name' => "Maya O'Brien"]))
            ->assertOk()->assertSee('<h4>Maya', false)->assertDontSee('<h4>Asha', false);
    }

    public function test_an_editor_can_edit_but_not_delete()
    {
        $id = $this->applicant->id;
        $this->signInWithPermissions(['codetrek.view', 'codetrek_applicant.update']);

        $this->get("/codetrek/edit/$id")->assertOk()->assertDontSee('confirm-delete');
        $this->post("/codetrek/edit/$id", $this->applicantForm())->assertRedirect(route('codetrek.index'));
        $this->assertSame('Ravi', $this->applicant->fresh()->first_name);
        $this->get("/codetrek/evaluate/$id")->assertOk();
        $this->post("/codetrek/update-Status/$id", ['action' => 'inactive'])->assertRedirect();
        $this->assertSame('inactive', $this->applicant->fresh()->status);

        $this->delete("/codetrek/delete/$id")->assertForbidden();
        $this->assertNotNull($this->applicant->fresh());
    }

    public function test_a_user_with_the_delete_permission_can_delete()
    {
        $id = $this->applicant->id;
        $this->signInWithPermissions(['codetrek.view', 'codetrek_applicant.update', 'codetrek_applicant.delete']);

        $this->get("/codetrek/edit/$id")->assertOk()->assertSee('confirm-delete');
        $this->delete("/codetrek/delete/$id")->assertRedirect(route('codetrek.index'));
        $this->assertSoftDeleted($this->applicant);
    }

    private function applicantForm(): array
    {
        return [
            'first_name' => 'Ravi',
            'last_name' => 'Kumar',
            'email_id' => 'ravi@example.com',
            'github_username' => 'ravi',
            'start_date' => '2026-12-01',
            'mentorId' => null,
            'domain' => null,
        ];
    }
}
