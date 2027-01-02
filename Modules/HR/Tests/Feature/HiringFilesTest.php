<?php

namespace Modules\HR\Tests\Feature;

use App\Helpers\FileHelper;
use App\Models\Setting;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\HR\Emails\Recruitment\SendOfferLetter;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\Application;
use Modules\HR\Entities\ApplicationMeta;
use Modules\HR\Entities\HrChannel;
use Modules\HR\Entities\Job;
use Modules\HR\Events\Recruitment\ApplicationCreated;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HiringFilesTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'Modules/HR/Database/Migrations/2026_12_30_150000_move_hiring_files_to_private_storage.php';

    private $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->storage = sys_get_temp_dir() . '/hiring-files-' . uniqid();
        $this->app->useStoragePath($this->storage);
        config([
            'filesystems.disks.local.root' => $this->storage . '/app',
            'filesystems.disks.public.root' => $this->storage . '/app/public',
        ]);
        Storage::forgetDisk(['local', 'public']);
        File::ensureDirectoryExists($this->storage . '/app/public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_applications_from_the_website_keep_each_resume_in_private_storage()
    {
        Http::fake(['*' => Http::response(['access_token' => 'test'])]);
        Event::fake([ApplicationCreated::class]);
        $this->createJob(['opportunity_id' => 77]);
        HrChannel::firstOrCreate(['name' => 'Website']);
        Tag::firstOrCreate(['slug' => 'new-application'], ['name' => 'New Application']);

        foreach (['asha', 'ravi'] as $name) {
            $this->post('/api/hr/applicants', [
                'opportunity_id' => 77,
                'first_name' => $name,
                'last_name' => 'Test',
                'email' => "{$name}@example.com",
                'phone' => '9999999999',
                'resume_file' => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4 resume of {$name}"),
            ])->assertRedirect();
        }

        $this->signInWithPermissions(['hr_recruitment_applications.view']);
        foreach (['asha', 'ravi'] as $name) {
            $application = Applicant::where('email', "{$name}@example.com")->first()->applications()->first();
            $response = $this->get($application->resume_link)->assertOk();
            $this->assertSame("%PDF-1.4 resume of {$name}", $response->streamedContent());
        }
        $this->assertSame([], File::allFiles($this->storage . '/app/public'));
    }

    public function test_staff_open_a_resume_saved_before_the_move()
    {
        $application = $this->createJobApplication(['resume' => '/storage/resume/2022/05/Asha Resume..pdf']);
        $this->saveFile('resume/2022/05/Asha Resume..pdf', 'old resume');
        $this->signInWithPermissions(['hr_recruitment_applications.view']);

        $response = $this->get($application->resume_link)->assertOk();

        $this->assertSame('old resume', $response->streamedContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
    }

    public function test_files_other_than_pdfs_and_images_are_downloaded()
    {
        $application = $this->createJobApplication(['resume' => 'resume/2026/12/page.html']);
        $this->saveFile('resume/2026/12/page.html', '<script></script>');
        $this->signInWithPermissions(['hr_recruitment_applications.view']);

        $response = $this->get($application->resume_link)->assertOk();

        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_a_resume_on_another_website_keeps_its_own_link()
    {
        $application = $this->createJobApplication(['resume' => 'https://example.com/storage/resume/asha.pdf']);
        $this->signInWithPermissions(['hr_recruitment_applications.view']);

        $this->assertSame('https://example.com/storage/resume/asha.pdf', $application->resume_link);
        $this->get($this->resumePage($application))->assertNotFound();
    }

    public function test_only_files_in_the_resume_folder_open_as_a_resume()
    {
        $this->saveFile('private.pdf', 'something else');
        $this->signInWithPermissions(['hr_recruitment_applications.view']);

        foreach (['/storage/resume/../private.pdf', 'private.pdf', 'resume/2026/12/missing.pdf', ''] as $resume) {
            $application = $this->createJobApplication(['resume' => $resume]);
            $this->get($this->resumePage($application))->assertNotFound();
        }
    }

    public function test_visitors_must_sign_in_to_open_hiring_files()
    {
        $application = $this->createJobApplication(['resume' => 'resume/2026/12/asha.pdf', 'offer_letter' => 'offer-letters/asha.pdf']);
        $this->saveFile('resume/2026/12/asha.pdf', 'resume');
        $this->saveFile('offer-letters/asha.pdf', 'letter');

        $this->get($this->resumePage($application))->assertRedirect('/login');
        $this->get("/hr/recruitment/job/{$application->id}/offer-letter")->assertRedirect('/login');
    }

    public function test_the_desired_resumes_page_links_to_the_portal()
    {
        $application = $this->createJobApplication(['resume' => '/storage/resume/2022/05/asha.pdf']);
        ApplicationMeta::create(['hr_application_id' => $application->id, 'key' => 'reasons_for_desired_resume', 'value' => 'Clear']);
        $this->signInWithPermissions(['hr_recruitment_applications.view']);

        $this->get(route('desired.resume', ['engineer', $application->hr_job_id]))
            ->assertOk()
            ->assertSee('href="' . $application->resume_link . '"', false)
            ->assertDontSee('/storage/resume');
    }

    public function test_offer_letters_are_saved_emailed_and_opened_from_private_storage()
    {
        Setting::updateOrCreate(['module' => 'hr', 'setting_key' => 'offer_letter_template'], ['setting_value' => 'Welcome']);
        $application = $this->createJobApplication(['offer_letter' => null]);

        $letter = FileHelper::generateOfferLetter($application);

        $this->assertStringStartsWith('%PDF', File::get($this->storage . '/app/' . $letter));
        $this->assertSame([], File::allFiles($this->storage . '/app/public'));

        $mail = (new SendOfferLetter($application, 'Offer', 'Hello'))->build();
        $this->assertSame([['local', $letter]], array_map(function ($file) {
            return [$file['disk'], $file['path']];
        }, $mail->diskAttachments));

        Role::firstOrCreate(['name' => 'hr-manager']);
        $this->signIn('hr-manager');
        $response = $this->get("/hr/recruitment/job/{$application->id}/offer-letter")->assertOk();
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_the_generate_button_saves_the_offer_letter_in_private_storage()
    {
        Setting::updateOrCreate(['module' => 'hr', 'setting_key' => 'offer_letter_template'], ['setting_value' => 'Welcome']);
        $application = $this->createJobApplication([]);
        $this->signInWithPermissions(['hr_recruitment_applications.update']);
        auth()->user()->assignRole(Role::firstOrCreate(['name' => 'hr-manager']));

        $this->get("/hr/recruitment/{$application->id}/save-offer-letter")->assertOk();

        $this->assertCount(1, File::files($this->storage . '/app/offer-letters'));
        $this->assertSame([], File::allFiles($this->storage . '/app/public'));
    }

    public function test_other_staff_cannot_open_offer_letters()
    {
        $application = $this->createJobApplication(['offer_letter' => 'offer-letters/asha.pdf']);
        $this->saveFile('offer-letters/asha.pdf', 'letter');
        Role::firstOrCreate(['name' => 'employee']);
        $this->signIn('employee');

        $this->get("/hr/recruitment/job/{$application->id}/offer-letter")->assertForbidden();
        $this->get("/hr/recruitment/{$application->id}/get-offer-letter")->assertForbidden();
        $this->get("/hr/recruitment/{$application->id}/save-offer-letter")->assertForbidden();
        $this->assertCount(1, File::files($this->storage . '/app/offer-letters'));
    }

    public function test_the_update_permission_alone_does_not_open_offer_letters()
    {
        $application = $this->createJobApplication(['offer_letter' => 'offer-letters/asha.pdf']);
        $this->saveFile('offer-letters/asha.pdf', 'letter');
        $this->signInWithPermissions(['hr_recruitment_applications.update']);

        $this->get("/hr/recruitment/job/{$application->id}/offer-letter")->assertForbidden();
        $this->get("/hr/recruitment/{$application->id}/get-offer-letter")->assertForbidden();
        $this->get("/hr/recruitment/{$application->id}/save-offer-letter")->assertForbidden();
    }

    public function test_hr_can_preview_an_offer_letter()
    {
        Setting::updateOrCreate(['module' => 'hr', 'setting_key' => 'offer_letter_template'], ['setting_value' => 'Welcome']);
        $application = $this->createJobApplication([]);
        $this->signInWithPermissions(['hr_recruitment_applications.update']);
        auth()->user()->assignRole(Role::firstOrCreate(['name' => 'hr-manager']));

        $response = $this->get("/hr/recruitment/{$application->id}/get-offer-letter")->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_migration_moves_the_files_already_saved()
    {
        $this->saveFile('public/resume/2022/05/asha.pdf', 'resume');
        $this->saveFile('public/offer-letters/asha.pdf', 'letter');
        $this->saveFile('public/contractlogo/logo.png', 'logo');

        $this->runMigration();
        $this->runMigration();

        $this->assertSame('resume', File::get($this->storage . '/app/resume/2022/05/asha.pdf'));
        $this->assertSame('letter', File::get($this->storage . '/app/offer-letters/asha.pdf'));
        $this->assertSame(['logo.png'], $this->publicFiles());
    }

    public function test_migration_joins_folders_and_loses_no_file()
    {
        $this->saveFile('offer-letters/old.pdf', 'older letter');
        $this->saveFile('offer-letters/same.pdf', 'private letter');
        $this->saveFile('public/offer-letters/same.pdf', 'public letter');
        $this->saveFile('resume/2022/05/ravi.pdf', 'resume of ravi');
        $this->saveFile('public/resume/2022/05/asha.pdf', 'resume of asha');

        $this->runMigration();

        $letters = array_map(function ($file) {
            return $file->getContents();
        }, File::files($this->storage . '/app/offer-letters'));
        sort($letters);
        $this->assertSame(['older letter', 'private letter', 'public letter'], $letters);
        $this->assertSame('private letter', File::get($this->storage . '/app/offer-letters/same.pdf'));
        $this->assertCount(2, File::files($this->storage . '/app/resume/2022/05'));
        $this->assertSame([], $this->publicFiles());
        $this->assertDirectoryDoesNotExist($this->storage . '/app/public/resume');
    }

    private function runMigration(): void
    {
        require_once base_path(self::MIGRATION);
        (new \MoveHiringFilesToPrivateStorage())->up();
    }

    private function publicFiles(): array
    {
        return array_map(function ($file) {
            return $file->getFilename();
        }, File::allFiles($this->storage . '/app/public'));
    }

    private function resumePage(Application $application): string
    {
        return "/hr/recruitment/application/{$application->id}/resume";
    }

    private function saveFile(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($this->storage . '/app/' . $path));
        File::put($this->storage . '/app/' . $path, $content);
    }

    private function createJob(array $attributes = []): Job
    {
        return Job::factory()->create($attributes + ['title' => 'Engineer']);
    }

    private function createJobApplication(array $attributes): Application
    {
        return Application::factory()->create($attributes + [
            'hr_applicant_id' => Applicant::factory()->create(['name' => 'Asha Test'])->id,
            'hr_job_id' => $this->createJob()->id,
            'status' => 'new',
        ]);
    }
}
