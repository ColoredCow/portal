<?php

namespace Modules\HR\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\Application;
use Modules\HR\Entities\ApplicationRound;
use Modules\HR\Entities\Job;
use Modules\HR\Entities\Round;
use Modules\User\Entities\User;
use Tests\TestCase;

class OnboardApplicantTest extends TestCase
{
    use RefreshDatabase;

    public function test_onboarding_gives_the_password_to_google_only()
    {
        $this->signIn();
        $application = Application::factory()->create([
            'hr_applicant_id' => Applicant::factory()->create(['name' => 'Asha Test'])->id,
            'hr_job_id' => Job::factory()->create(['title' => 'Engineer'])->id,
        ]);
        $round = ApplicationRound::create([
            'hr_application_id' => $application->id,
            'hr_round_id' => Round::create(['name' => 'Test round'])->id,
            'scheduled_person_id' => auth()->id(),
        ]);
        $applicant = Mockery::mock($application->applicant)->makePartial();
        $applicant->name = 'Asha Test';
        $applicant->shouldReceive('onboard')->once()
            ->with(Mockery::pattern('/^asha@/'), 'first-password', ['designation' => 'Engineer']);
        $round->setRelation('application', $application->setRelation('applicant', $applicant));

        $round->_update([
            'action' => 'onboard',
            'next_round' => null,
            'onboard_email' => 'asha',
            'onboard_password' => 'first-password',
            'designation' => 'Engineer',
            'reviews' => [],
        ]);

        $user = User::where('name', 'Asha Test')->firstOrFail();
        $this->assertSame('google', $user->provider);
        $this->assertNull($user->password);
        $this->assertSame('onboarded', $application->fresh()->status);
    }
}
