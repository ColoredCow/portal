<?php

namespace Modules\HR\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\ApplicantMeta;
use Modules\HR\Http\Requests\ApplicantMetaRequest;
use Modules\HR\Services\ApplicantService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JoinerDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'Modules/HR/Database/Migrations/2026_12_29_150000_move_joiner_documents_to_private_storage.php';

    private $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->storage = sys_get_temp_dir() . '/joiner-documents-' . uniqid();
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_new_documents_are_saved_in_the_private_folder()
    {
        $joiner = Applicant::factory()->create(['email' => 'asha@example.com']);
        $scan = UploadedFile::fake()->create('scan.pdf', 5, 'application/pdf');

        $fields = array_merge(config('hr.applicant_form-details'), config('hr.encrypted-applicant-details'));
        $form = array_fill_keys(array_keys($fields), 'text') + ['hr_applicant_id' => $joiner->id];

        app(ApplicantService::class)->storeApplicantOnboardingDetails(
            ApplicantMetaRequest::create('/', 'POST', $form, [], ['aadhar_card_scanned' => $scan])
        );

        $this->assertFileExists($this->privatePath("aadhar_card_scanned{$joiner->id}.pdf"));
        $this->assertFileDoesNotExist($this->publicPath("aadhar_card_scanned{$joiner->id}.pdf"));
    }

    public function test_joiner_opens_each_document_from_the_details_page()
    {
        $joiner = $this->createJoiner('asha@example.com');

        $page = $this->get("/showApplicantFormDetails/{$joiner->id}/" . encrypt($joiner->email))->assertOk();
        $links = $this->documentLinks($page->getContent());

        $this->assertCount(4, $links);
        foreach ($links as $link) {
            $response = $this->get($link)->assertOk();
            $this->assertStringContainsString("scan of {$joiner->id}", $response->getFile()->getContent());
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
        }
    }

    public function test_documents_refuse_a_link_that_does_not_belong_to_the_joiner()
    {
        $joiner = $this->createJoiner('asha@example.com');
        $other = $this->createJoiner('ravi@example.com');

        $this->get("/joinerDocument/{$joiner->id}/aadhar_card_scanned/x")->assertForbidden();
        $this->get("/joinerDocument/{$joiner->id}/aadhar_card_scanned/" . encrypt($other->email))->assertForbidden();
    }

    public function test_pages_without_a_link_ask_for_a_sign_in()
    {
        $joiner = $this->createJoiner('asha@example.com');

        $this->get("/joinerDocument/{$joiner->id}/aadhar_card_scanned")->assertRedirect('/login');
        $this->get("/showApplicantFormDetails/{$joiner->id}")->assertRedirect('/login');
    }

    public function test_other_staff_cannot_open_joiner_details()
    {
        $joiner = $this->createJoiner('asha@example.com');
        Role::create(['name' => 'employee']);
        $this->signIn('employee');

        $this->get("/joinerDocument/{$joiner->id}/aadhar_card_scanned")->assertForbidden();
        $this->get("/showApplicantFormDetails/{$joiner->id}")->assertForbidden();
    }

    #[DataProvider('hrRoles')]
    public function test_hr_opens_joiner_details_without_the_email_link(string $role)
    {
        $joiner = $this->createJoiner('asha@example.com');
        Role::create(['name' => $role]);
        $this->signIn($role);

        $page = $this->get("/showApplicantFormDetails/{$joiner->id}")->assertOk();
        $links = $this->documentLinks($page->getContent());

        $this->assertCount(4, $links);
        $this->get($links[0])->assertOk();
    }

    public static function hrRoles(): array
    {
        return [['super-admin'], ['admin'], ['hr-manager']];
    }

    public function test_missing_details_and_documents_are_not_found()
    {
        $joiner = $this->createJoiner('asha@example.com');
        $empty = Applicant::factory()->create(['email' => 'new@example.com']);
        $token = encrypt($joiner->email);

        $this->get("/joinerDocument/{$joiner->id}/something_else/{$token}")->assertNotFound();
        $this->get("/showApplicantFormDetails/{$empty->id}/" . encrypt($empty->email))->assertNotFound();

        File::deleteDirectory($this->storage . '/app');
        $this->get("/joinerDocument/{$joiner->id}/aadhar_card_scanned/{$token}")->assertNotFound();
    }

    public function test_migration_moves_the_documents_already_saved()
    {
        File::ensureDirectoryExists($this->publicPath(''));
        File::put($this->publicPath('aadhar_card_scanned7.pdf'), 'old scan');

        $this->runMigration();

        $this->assertSame('old scan', File::get($this->privatePath('aadhar_card_scanned7.pdf')));
        $this->assertDirectoryDoesNotExist($this->publicPath(''));

        $this->runMigration();
        $this->assertFileExists($this->privatePath('aadhar_card_scanned7.pdf'));
    }

    public function test_migration_keeps_newer_private_documents()
    {
        File::ensureDirectoryExists($this->publicPath(''));
        File::ensureDirectoryExists($this->privatePath(''));
        File::put($this->publicPath('aadhar_card_scanned7.pdf'), 'old scan');
        File::put($this->publicPath('aadhar_card_scanned8.pdf'), 'only scan');
        File::put($this->privatePath('aadhar_card_scanned7.pdf'), 'new scan');

        try {
            $this->runMigration();
            $this->fail('The migration must report documents it could not move.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('aadhar', $e->getMessage());
        }

        $this->assertSame('new scan', File::get($this->privatePath('aadhar_card_scanned7.pdf')));
        $this->assertSame('only scan', File::get($this->privatePath('aadhar_card_scanned8.pdf')));
        $this->assertSame('old scan', File::get($this->publicPath('aadhar_card_scanned7.pdf')));
    }

    private function runMigration(): void
    {
        require_once base_path(self::MIGRATION);
        (new \MoveJoinerDocumentsToPrivateStorage())->up();
    }

    private function createJoiner(string $email): Applicant
    {
        $joiner = Applicant::factory()->create(['email' => $email]);
        foreach (config('hr.applicant_form-details') as $label) {
            ApplicantMeta::create(['hr_applicant_id' => $joiner->id, 'key' => $label, 'value' => 'text']);
        }
        foreach (config('hr.encrypted-applicant-details') as $label) {
            ApplicantMeta::create(['hr_applicant_id' => $joiner->id, 'key' => $label, 'value' => encrypt('1111')]);
        }
        File::ensureDirectoryExists($this->privatePath(''));
        foreach (config('hr.applicant_upload_details') as $key => $label) {
            ApplicantMeta::create(['hr_applicant_id' => $joiner->id, 'key' => $label, 'value' => "{$key}{$joiner->id}.pdf"]);
            File::put($this->privatePath("{$key}{$joiner->id}.pdf"), "scan of {$joiner->id}");
        }

        return $joiner;
    }

    private function documentLinks(string $html): array
    {
        preg_match_all('#href="([^"]*/joinerDocument/[^"]*)"#', $html, $matches);

        return array_map('html_entity_decode', $matches[1]);
    }

    private function privatePath(string $file): string
    {
        return $this->storage . '/app/Employee-Documents-Details/' . $file;
    }

    private function publicPath(string $file): string
    {
        return $this->storage . '/app/public/Employee-Documents-Details/' . $file;
    }
}
