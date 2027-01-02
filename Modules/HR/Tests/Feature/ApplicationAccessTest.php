<?php

namespace Modules\HR\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\Application;
use Modules\HR\Entities\ApplicationRound;
use Modules\HR\Entities\Job;
use Modules\HR\Entities\Round;
use Modules\User\Entities\User;
use Tests\TestCase;

class ApplicationAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_job_applications_follow_the_recruitment_permissions()
    {
        $application = $this->createJobApplication('job');

        $this->signIn();
        $this->assertFalse(auth()->user()->can('view', $application));

        $this->signInWithPermissions(['hr_volunteers_applications.view', 'hr_volunteers_applications.update']);
        $this->assertFalse(auth()->user()->can('view', $application));
        $this->assertFalse(auth()->user()->can('update', $application));

        $this->signInWithPermissions(['hr_recruitment_applications.view']);
        $this->assertTrue(auth()->user()->can('view', $application));
        $this->assertFalse(auth()->user()->can('update', $application));

        $this->signInWithPermissions(['hr_recruitment_applications.update']);
        $this->assertTrue(auth()->user()->can('update', $application));
    }

    public function test_volunteer_applications_follow_the_volunteer_permissions()
    {
        $application = $this->createJobApplication('volunteer');

        $this->signInWithPermissions(['hr_recruitment_applications.view', 'hr_recruitment_applications.update']);
        $this->assertFalse(auth()->user()->can('view', $application));
        $this->assertFalse(auth()->user()->can('update', $application));

        $this->signInWithPermissions(['hr_volunteers_applications.view', 'hr_volunteers_applications.update']);
        $this->assertTrue(auth()->user()->can('view', $application));
        $this->assertTrue(auth()->user()->can('update', $application));
    }

    public function test_people_without_the_permission_cannot_open_or_change_an_application()
    {
        $application = $this->createJobApplication('job');
        $volunteer = $this->createJobApplication('volunteer');
        $round = $this->createRound($application);
        $this->signIn();

        foreach ([
            ['GET', "/hr/recruitment/job/{$application->id}/edit"],
            ['GET', "/hr/recruitment/internship/{$application->id}/edit"],
            ['GET', "/hr/applications/volunteer/{$volunteer->id}/edit"],
            ['GET', "/hr/recruitment/applicant/details/show/{$application->id}"],
            ['GET', "/hr/recruitment/application/{$application->id}/resume"],
            ['GET', "/hr/recruitment/application/{$application->id}/handover"],
            ['GET', "/hr/recruitment/application/{$application->id}/assign-to"],
            ['GET', "/hr/recruitment/{$application->id}/get-offer-letter"],
            ['GET', "/hr/recruitment/{$application->id}/save-offer-letter"],
            ['POST', "/hr/recruitment/{$application->id}/sendmail"],
            ['GET', "/hr/recruitment/finishinterview?documentId={$round->id}"],
            ['PUT', "/hr/recruitment/applications/rounds/{$round->id}"],
            ['POST', "/hr/recruitment/application-round/{$round->id}/sendmail"],
            ['POST', "/hr/recruitment/applicationround/{$round->id}/mail-content/confirm"],
            ['POST', "/hr/recruitment/applicationround/{$round->id}/follow-up"],
            ['GET', "/hr/evaluation/{$round->id}"],
            ['PUT', "/hr/evaluation/{$round->id}"],
        ] as [$method, $uri]) {
            $this->assertSame(403, $this->call($method, $uri)->status(), "{$method} {$uri}");
        }
    }

    public function test_a_person_saves_only_the_kind_of_application_they_look_after()
    {
        $job = $this->createJobApplication('job');
        $volunteer = $this->createJobApplication('volunteer');

        $this->signInWithPermissions(['hr_volunteers_applications.view', 'hr_volunteers_applications.update']);
        $this->put("/hr/recruitment/job/{$job->id}", ['action' => 'none'])->assertForbidden();

        $this->signInWithPermissions(['hr_recruitment_applications.view', 'hr_recruitment_applications.update']);
        $this->put("/hr/recruitment/job/{$volunteer->id}", ['action' => 'none'])->assertForbidden();
        $this->put("/hr/recruitment/job/{$job->id}", ['action' => 'none'])->assertRedirect();
    }

    public function test_an_interview_round_follows_the_permissions_of_its_application()
    {
        $round = $this->createRound($this->createJobApplication('job'));

        $this->signInWithPermissions(['hr_recruitment_applications.view']);
        $this->assertTrue(auth()->user()->can('view', $round));
        $this->put("/hr/evaluation/{$round->id}")->assertForbidden();

        $this->signInWithPermissions(['hr_recruitment_applications.update']);
        $this->assertTrue(auth()->user()->can('update', $round));
    }

    public function test_only_recruiters_mark_a_desired_resume()
    {
        $application = $this->createJobApplication('job');
        $remove = "/hr/recruitment/delete-response/{$application->id}/{$application->hr_job_id}";

        $this->signInWithPermissions(['hr_recruitment_applications.view']);
        $this->post("/hr/recruitment/store-response/{$application->id}", ['body' => 'Clear'])->assertForbidden();
        $this->post("/hr/recruitment/edit-response/{$application->id}/{$application->hr_job_id}", ['body' => 'Clear'])->assertForbidden();
        $this->get($remove)->assertForbidden();
        $this->assertEquals(0, $application->fresh()->is_desired_resume);

        $this->signInWithPermissions(['hr_recruitment_applications.update']);
        $this->post("/hr/recruitment/store-response/{$application->id}", ['body' => 'Clear'])->assertOk();
        $this->assertEquals(1, $application->fresh()->is_desired_resume);
        $this->get($remove)->assertRedirect();
        $this->assertEquals(0, $application->fresh()->is_desired_resume);
    }

    private function createJobApplication(string $type): Application
    {
        return Application::factory()->create([
            'hr_applicant_id' => Applicant::factory()->create()->id,
            'hr_job_id' => Job::factory()->create(['title' => 'Engineer', 'type' => $type])->id,
            'status' => 'new',
        ]);
    }

    private function createRound(Application $application): ApplicationRound
    {
        return ApplicationRound::create([
            'hr_application_id' => $application->id,
            'hr_round_id' => Round::firstOrCreate(['name' => 'Introductory call'])->id,
            'scheduled_date' => now(),
            'scheduled_person_id' => User::factory()->create()->id,
        ]);
    }
}
