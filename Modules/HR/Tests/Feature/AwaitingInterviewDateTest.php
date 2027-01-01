<?php

namespace Modules\HR\Tests\Feature;

use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\Application;
use Modules\HR\Entities\ApplicationRound;
use Modules\HR\Entities\Job;
use Modules\HR\Entities\Round;
use Modules\HR\Events\FollowUpEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AwaitingInterviewDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-15 15:00:00');
        $this->signIn();
    }

    public function test_applications_need_no_follow_up_before_four_full_days()
    {
        $application = $this->createApplicationWaitingSince('2027-01-12 09:00:00');

        $this->checkFollowUps();

        $this->assertFalse($application->hasTag('need-follow-up'));
        Event::assertNotDispatched(FollowUpEvent::class);
    }

    public function test_applications_need_a_follow_up_after_four_full_days()
    {
        $application = $this->createApplicationWaitingSince('2027-01-11 09:00:00');

        $this->checkFollowUps();

        $this->assertTrue($application->hasTag('need-follow-up'));
        Event::assertDispatched(FollowUpEvent::class);
    }

    #[DataProvider('waitingDays')]
    public function test_the_application_list_shows_the_full_days_of_waiting($waitingSince, $expectedText)
    {
        $application = $this->createApplicationWaitingSince($waitingSince);

        $html = view('hr::application.render-application-row', [
            'application' => $application,
            'applicantId' => null,
            'openApplicationsCountForJobs' => [$application->job->title => 1],
        ])->render();

        $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
        $this->assertStringEndsWith($expectedText, $text);
    }

    public static function waitingDays()
    {
        return [
            'three days and a few hours' => ['2027-01-11 15:00:00', 'Awaiting confirmation • days 3'],
            'one day and a few hours' => ['2027-01-13 15:00:00', 'Awaiting confirmation • day 1'],
            'since this morning' => ['2027-01-15 09:00:00', 'Awaiting confirmation'],
        ];
    }

    private function checkFollowUps()
    {
        Event::fake([FollowUpEvent::class]);
        $this->artisan('hr:check-follow-ups')->assertSuccessful();
    }

    private function createApplicationWaitingSince($conductedDate): Application
    {
        Tag::firstOrCreate(['slug' => 'need-follow-up'], ['name' => 'Need follow up']);
        $application = Application::factory()->create([
            'hr_applicant_id' => Applicant::factory()->create()->id,
            'hr_job_id' => Job::factory()->create()->id,
            'status' => 'in-progress',
        ]);
        $this->createRound($application, 'Resume Screening', [
            'conducted_date' => $conductedDate,
            'conducted_person_id' => auth()->id(),
            'round_status' => 'confirmed',
            'is_latest' => false,
        ]);
        $this->createRound($application, 'Technical Interview', ['is_latest' => true]);

        return $application;
    }

    private function createRound(Application $application, $name, array $attributes)
    {
        ApplicationRound::create($attributes + [
            'hr_application_id' => $application->id,
            'hr_round_id' => Round::firstOrCreate(['name' => $name])->id,
            'scheduled_person_id' => auth()->id(),
        ]);
    }
}
