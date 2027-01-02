<?php

namespace Modules\HR\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\ApplicantMeta;
use Tests\TestCase;

class JoinerFormAccessTest extends TestCase
{
    use RefreshDatabase;

    private $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->storage = sys_get_temp_dir() . '/joiner-form-' . uniqid();
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_joiner_opens_the_pages_from_their_own_link()
    {
        $joiner = $this->createJoiner('asha@example.com');
        $token = encrypt($joiner->email);

        $this->get("/viewForm/{$joiner->id}/{$token}")->assertOk()->assertSee('12 Old Street');
        $this->get("/formSubmitted/{$joiner->id}/{$token}")->assertOk();
        $this->get(route('hr.applicant.show-onboarding-applicant-form-details', [$joiner->id, $token]))->assertOk()->assertSee('111122223333');
    }

    public function test_pages_refuse_a_link_that_does_not_belong_to_the_joiner()
    {
        $joiner = $this->createJoiner('asha@example.com');
        $other = $this->createJoiner('ravi@example.com');

        foreach (['x', $joiner->email, encrypt($other->email)] as $token) {
            $this->get("/viewForm/{$joiner->id}/{$token}")->assertForbidden()->assertDontSee('12 Old Street');
            $this->get("/formSubmitted/{$joiner->id}/{$token}")->assertForbidden();
            $this->get("/showApplicantFormDetails/{$joiner->id}/{$token}")->assertForbidden()->assertDontSee('111122223333');
        }
    }

    public function test_details_do_not_open_with_only_a_number()
    {
        $joiner = $this->createJoiner('asha@example.com');

        $this->get("/showApplicantFormDetails/{$joiner->id}")->assertRedirect('/login')->assertDontSee('111122223333');
        $this->get('/viewForm/99999999/' . encrypt($joiner->email))->assertForbidden();
    }

    public function test_joiner_can_submit_the_form()
    {
        $joiner = Applicant::factory()->create(['email' => 'asha@example.com']);

        $this->post('/storeApprovedApplicantDetails', $this->formFor($joiner, encrypt($joiner->email)))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hr_applicant_meta', ['hr_applicant_id' => $joiner->id, 'key' => 'Bank Name', 'value' => 'New Bank']);
    }

    public function test_nobody_can_submit_the_form_for_another_joiner()
    {
        $joiner = $this->createJoiner('asha@example.com');
        $other = $this->createJoiner('ravi@example.com');

        $this->post('/storeApprovedApplicantDetails', $this->formFor($joiner, encrypt($other->email)))->assertForbidden();
        $this->post('/storeApprovedApplicantDetails', $this->formFor($joiner, null))->assertForbidden();

        $this->assertDatabaseMissing('hr_applicant_meta', ['hr_applicant_id' => $joiner->id, 'value' => 'New Bank']);
    }

    private function createJoiner(string $email): Applicant
    {
        $joiner = Applicant::factory()->create(['email' => $email]);
        foreach (array_merge(config('hr.applicant_form-details'), config('hr.applicant_upload_details')) as $label) {
            ApplicantMeta::create(['hr_applicant_id' => $joiner->id, 'key' => $label, 'value' => '12 Old Street']);
        }
        foreach (config('hr.encrypted-applicant-details') as $label) {
            ApplicantMeta::create(['hr_applicant_id' => $joiner->id, 'key' => $label, 'value' => encrypt('111122223333')]);
        }

        return $joiner;
    }

    private function formFor(Applicant $joiner, ?string $token): array
    {
        $scan = function (string $name) {
            return UploadedFile::fake()->create($name, 5, 'application/pdf');
        };

        return [
            'preferred_name' => 'Asha',
            'date_of_birth' => '2000-01-01',
            'father_name' => 'Father',
            'mother_name' => 'Mother',
            'current_address' => 'New Street',
            'permanent_address' => 'New Street',
            'emergency_contact_number' => 1234567890,
            'blood_group' => 'O',
            'illness' => 'None',
            'head_shot_image' => $scan('head.pdf'),
            'aadhar_card_number' => 111122223333,
            'aadhar_card_scanned' => $scan('aadhar.pdf'),
            'pan_card_number' => 12345,
            'scanned_copy_pan_card' => $scan('pan.pdf'),
            'acc_holder_name' => 'Asha',
            'bank_name' => 'New Bank',
            'acc_number' => 123456,
            'ifsc_code' => 'TEST0000001',
            'passbook_first_page_img' => $scan('passbook.pdf'),
            'uan_number' => 123456,
            'hr_applicant_id' => $joiner->id,
            'hr_applicant_email' => $token,
        ];
    }
}
