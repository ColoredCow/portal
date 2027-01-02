<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Rules\UploadedFileType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Client\Entities\Client;
use Modules\Client\Entities\ClientContract;
use Modules\Client\Entities\Country;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\ApplicantMeta;
use Modules\HR\Entities\HrChannel;
use Modules\HR\Entities\Job;
use Modules\HR\Events\Recruitment\ApplicationCreated;
use Modules\Invoice\Emails\SendInvoiceMail;
use Modules\Invoice\Emails\SendPendingInvoiceMail;
use Modules\Invoice\Entities\Invoice;
use Modules\Project\Entities\Project;
use Modules\Project\Entities\ProjectContract;
use Modules\ProjectContract\Entities\ProjectContractMeta;
use Modules\ProjectContract\Http\Requests\ProjectContractRequest;
use Modules\ProjectContract\Services\ProjectContractService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sends real files, because the files that UploadedFile::fake() makes report a type based on their name.
 */
class UploadedFilesTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n";
    private const PHP = "<?php\necho 'hello';\n";
    private const WORD_PARTS = '<Types><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>';
    private const GENERATED_NAME = '/^([a-z0-9-]+-)?[A-Za-z0-9]{20}\.[a-z]+$/';

    private $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->storage = sys_get_temp_dir() . '/uploaded-files-' . uniqid();
        $this->app->useStoragePath($this->storage . '/storage');
        config([
            'filesystems.default' => 'local',
            'filesystems.disks.local.root' => $this->storage . '/storage/app',
            'filesystems.disks.public.root' => $this->storage . '/storage/app/public',
        ]);
        Storage::forgetDisk(['local', 'public']);
        File::ensureDirectoryExists($this->storage . '/uploads');
        File::ensureDirectoryExists($this->storage . '/storage/app');
        Http::fake(['*' => Http::response(['access_token' => 'test'])]);
        Gate::before(function () {
            return true;
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    /**
     * Every upload: the field, and the extension of a normal file.
     */
    public static function uploads(): array
    {
        return array_map(function ($upload) {
            return array_slice($upload, 0, 3);
        }, self::uploadsWithLimits());
    }

    /**
     * Every upload, with the largest size it accepts in kilobytes.
     */
    public static function uploadsWithLimits(): array
    {
        return [
            'resume from the website' => ['resumeFromApi', 'resume_file', 'pdf', 5120],
            'resume added by staff' => ['resumeFromStaff', 'resume_file', 'pdf', 5120],
            'applications import' => ['applicationsImport', 'excel_file', 'xlsx', 10240],
            'joiner photo' => ['joinerDocument', 'head_shot_image', 'png', 10240],
            'joiner aadhar card' => ['joinerDocument', 'aadhar_card_scanned', 'pdf', 10240],
            'joiner pan card' => ['joinerDocument', 'scanned_copy_pan_card', 'pdf', 10240],
            'joiner passbook' => ['joinerDocument', 'passbook_first_page_img', 'pdf', 10240],
            'client contract' => ['clientContract', 'contract_file', 'pdf', 10240],
            'contract of a new project' => ['newProjectContract', 'contract_file', 'pdf', 10240],
            'project contract' => ['projectContract', 'contract_file', 'pdf', 10240],
            'delivery report' => ['deliveryReport', 'invoiceTerms.0.delivery_report', 'pdf', 10240],
            'invoice' => ['newInvoice', 'invoice_file', 'pdf', 10240],
            'invoice replacement' => ['updatedInvoice', 'invoice_file', 'pdf', 10240],
            'old finance invoice' => ['oldFinanceInvoice', 'invoice_file', 'pdf', 10240],
            'book image' => ['bookImage', 'book_image', 'png', 10240],
            'contract logo' => ['contractLogo', 'logo_img', 'png', 2048],
        ];
    }

    #[DataProvider('uploads')]
    public function test_files_of_other_types_are_refused(string $upload, string $field, string $extension)
    {
        $normal = $this->content($extension);
        $files = [
            'a PHP file' => ['x.php', self::PHP],
            'a PHP file named as a normal file' => ["x.{$extension}", self::PHP],
            'a normal file named as a PHP file' => ['x.php', $normal],
            'a PDF named as a PHP file' => ['x.php', self::PDF],
            'another PHP extension' => ['x.PhTml', $normal],
            'a normal extension before the last one' => ["x.{$extension}.php", $normal],
            'no extension' => ['x', $normal],
            'a web page' => ['x.html', '<html><script></script></html>'],
        ];

        foreach ($files as $description => [$name, $content]) {
            $errors = $this->errorsFor($this->$upload($this->file($name, $content), $field));
            $this->assertArrayHasKey($field, $errors, "{$description} was accepted");
            $this->assertSame([], $this->storedFiles(), "{$description} was stored");
        }
    }

    #[DataProvider('uploadsWithLimits')]
    public function test_large_files_are_refused(string $upload, string $field, string $extension, int $limit)
    {
        $content = str_pad($this->content($extension), ($limit + 1) * 1024, "\0");

        $errors = $this->errorsFor($this->$upload($this->file("x.{$extension}", $content), $field));

        $this->assertStringContainsString((string) $limit, implode(' ', $errors[$field] ?? []));
        $this->assertSame([], $this->storedFiles());
    }

    #[DataProvider('uploads')]
    public function test_normal_files_are_stored_under_a_generated_name(string $upload, string $field, string $extension)
    {
        Excel::fake();
        $response = $this->$upload($this->file("My File.{$extension}", $this->content($extension)), $field);

        if ($upload !== 'oldFinanceInvoice') {
            // The old finance page stores the file, then fails on a billings table that no migration creates.
            $this->assertSame([], $this->errorsFor($response));
        }
        if (in_array($upload, ['applicationsImport', 'bookImage'])) {
            // The portal reads these files and does not keep them.
            $this->assertSame([], $this->storedFiles());

            return;
        }

        $stored = $this->storedFiles();
        $name = basename($stored[0] ?? '');
        $this->assertCount($upload === 'joinerDocument' ? 4 : 1, $stored);
        $this->assertStringNotContainsStringIgnoringCase('file', $name);
        if ($upload === 'joinerDocument') {
            $joiner = Applicant::where('email', 'asha@example.com')->first();
            $document = ApplicantMeta::where('hr_applicant_id', $joiner->id)->where('key', config("hr.applicant_upload_details.{$field}"))->value('value');
            $this->assertSame("{$field}{$joiner->id}.{$extension}", $document);
            $this->assertFileExists(storage_path("app/Employee-Documents-Details/{$document}"));
        } else {
            $this->assertMatchesRegularExpression(self::GENERATED_NAME, $name);
            $this->assertSame($extension, pathinfo($name, PATHINFO_EXTENSION));
        }
    }

    public function test_word_resumes_are_accepted()
    {
        $this->assertSame([], $this->errorsFor($this->resumeFromApi($this->file('Resume.DOCX', $this->content('docx')), 'resume_file')));
        $this->assertSame([], $this->errorsFor($this->resumeFromApi($this->file('Resume.doc', $this->content('doc')), 'resume_file')));

        $extensions = array_map(function ($path) {
            return pathinfo($path, PATHINFO_EXTENSION);
        }, $this->storedFiles());
        $this->assertEqualsCanonicalizing(['doc', 'docx'], $extensions);
    }

    public function test_word_files_are_accepted_whatever_the_order_of_their_parts()
    {
        $file = $this->file('Resume.docx', $this->zip([
            'docProps/app.xml' => '<Properties/>',
            '[Content_Types].xml' => self::WORD_PARTS,
            'word/document.xml' => '<document/>',
        ]));

        $this->assertSame('docx', UploadedFileType::extension($file, UploadedFileType::DOCUMENTS));
    }

    public function test_zip_files_named_as_office_files_are_refused()
    {
        $plain = $this->zip(['run.php' => self::PHP]);
        $excel = $this->content('xlsx');

        $this->assertArrayHasKey('resume_file', $this->errorsFor($this->resumeFromApi($this->file('x.docx', $plain), 'resume_file')));
        $this->assertArrayHasKey('resume_file', $this->errorsFor($this->resumeFromApi($this->file('x.docx', $excel), 'resume_file')));
        $this->assertArrayHasKey('excel_file', $this->errorsFor($this->applicationsImport($this->file('x.xlsx', $plain), 'excel_file')));
        $this->assertSame([], $this->storedFiles());
    }

    public function test_an_application_with_a_resume_link_and_no_file_is_accepted()
    {
        $this->resumeFromApi(null, 'resume_file', ['resume' => 'https://example.com/asha.pdf'])->assertRedirect();

        $application = Applicant::where('email', 'asha@example.com')->first()->applications()->first();
        $this->assertSame('https://example.com/asha.pdf', $application->resume);
    }

    public function test_the_api_answers_with_the_errors()
    {
        $this->resumeFromApi($this->file('x.php', self::PHP), 'resume_file')
            ->assertStatus(422)
            ->assertJsonPath('errors.resume_file.0', 'The resume file must be a file of type: pdf, doc, docx.');
    }

    public function test_csv_files_can_be_imported()
    {
        Excel::fake();
        $response = $this->applicationsImport($this->file('applications.csv', "first_name,last_name\nAsha,Test\n"), 'excel_file');

        $this->assertSame([], $this->errorsFor($response));
    }

    public function test_stored_contracts_and_reports_open_from_the_portal()
    {
        $this->clientContract($this->file('a.pdf', self::PDF), 'contract_file');
        $this->projectContract($this->file('a.pdf', self::PDF), 'contract_file');
        $this->deliveryReport($this->file('a.pdf', self::PDF), 'invoiceTerms.0.delivery_report');

        $links = [
            route('client.pdf.show', ClientContract::latest('id')->first()),
            route('pdf.show', ProjectContract::latest('id')->first()),
            route('delivery-report.show', Project::latest('id')->first()->invoiceTerms()->first()),
        ];
        foreach ($links as $link) {
            $this->assertSame(self::PDF, $this->get($link)->assertOk()->streamedContent());
        }
    }

    public function test_an_uploaded_invoice_opens_and_is_emailed_under_its_number()
    {
        $this->newInvoice($this->file('a.pdf', self::PDF), 'invoice_file');
        $invoice = Invoice::latest('id')->first();

        $this->get(route('invoice.get-file', [$invoice->id, basename($invoice->file_path)]))->assertOk();

        $email = ['to' => 'a@example.com', 'to_name' => 'A', 'from' => 'b@example.com', 'from_name' => 'B', 'cc' => [], 'bcc' => [], 'subject' => 'Invoice', 'body' => 'Invoice'];
        foreach ([new SendInvoiceMail($invoice, $invoice->invoice_number, $email), new SendPendingInvoiceMail($invoice, $email)] as $mail) {
            $this->assertSame("{$invoice->invoice_number}.pdf", $mail->build()->attachments[0]['options']['as']);
        }
    }

    public function test_an_old_finance_invoice_opens_from_its_link()
    {
        $this->oldFinanceInvoice($this->file('a.pdf', self::PDF), 'invoice_file');

        $path = \App\Models\Finance\Invoice::latest('id')->first()->file_path;
        $this->assertSame(self::PDF, $this->get("/finance/invoices/download/{$path}")->assertOk()->getContent());
    }

    public function test_a_project_file_is_checked_whatever_the_section()
    {
        $project = $this->project();
        $response = $this->from('/')->post(route('project.update', $project), [
            'create_project' => 'other',
            'update_section' => 'project_details',
            'contract_file' => $this->file('x.php', self::PHP),
        ]);

        $this->assertArrayHasKey('contract_file', $this->errorsFor($response));
    }

    public function test_a_name_is_never_generated_for_an_unchecked_file()
    {
        $this->expectExceptionMessage('This type of file is not allowed.');

        UploadedFileType::storageName($this->file('x.pdf', self::PHP), UploadedFileType::PDF);
    }

    public function test_a_name_is_never_generated_for_a_type_the_upload_does_not_accept()
    {
        $this->expectExceptionMessage('This type of file is not allowed.');

        UploadedFileType::storageName($this->file('x.csv', "name\nAsha\n"), UploadedFileType::PDF);
    }

    private function resumeFromApi(?UploadedFile $file, string $field, array $data = [])
    {
        return $this->postResume('/api/hr/applicants', $file, $field, $data);
    }

    private function resumeFromStaff(UploadedFile $file, string $field)
    {
        $this->signIn();

        return $this->postResume(route('hr.applicant.store'), $file, $field);
    }

    private function postResume(string $url, ?UploadedFile $file, string $field, array $data = [])
    {
        Event::fake([ApplicationCreated::class]);
        Job::where('opportunity_id', 77)->exists() ?: Job::factory()->create(['opportunity_id' => 77, 'title' => 'Engineer']);
        HrChannel::firstOrCreate(['name' => 'Website']);
        Tag::firstOrCreate(['slug' => 'new-application'], ['name' => 'New Application']);

        return $this->from('/')->post($url, $data + array_filter([
            'opportunity_id' => 77,
            'first_name' => 'Asha',
            'last_name' => 'Test',
            'email' => 'asha@example.com',
            'phone' => '9999999999',
            $field => $file,
        ]));
    }

    private function applicationsImport(UploadedFile $file, string $field)
    {
        $this->signIn();

        return $this->from('/')->post(route('hr.applications.excel-import'), [
            'job_id' => Job::factory()->create(['title' => 'Engineer'])->id,
            $field => $file,
        ]);
    }

    private function joinerDocument(UploadedFile $file, string $field)
    {
        $joiner = Applicant::where('email', 'asha@example.com')->first() ?: Applicant::factory()->create(['email' => 'asha@example.com']);
        $form = array_fill_keys(array_keys(array_merge(config('hr.applicant_form-details'), config('hr.encrypted-applicant-details'))), '12345');
        $documents = [];
        foreach (array_keys(config('hr.applicant_upload_details')) as $document) {
            $documents[$document] = $this->file('scan.pdf', self::PDF);
        }

        return $this->from('/')->post(route('hr.applicant.store-approved-applicants-details'), array_merge($form, $documents, [
            'date_of_birth' => '2000-01-01',
            'hr_applicant_id' => $joiner->id,
            'hr_applicant_email' => encrypt($joiner->email),
            $field => $file,
        ]));
    }

    private function clientContract(UploadedFile $file, string $field)
    {
        $this->signIn();
        $client = Client::factory()->create();

        return $this->from('/')->post(route('client.update', $client), [
            'section' => 'contract',
            'submit_action' => 'next',
            'name' => $client->name,
            $field => $file,
        ]);
    }

    private function newProjectContract(UploadedFile $file, string $field)
    {
        $this->signIn();

        return $this->from('/')->post(route('project.store'), [
            'create_project' => 'create_project',
            'name' => 'Project ' . uniqid(),
            'client_id' => Client::factory()->create()->id,
            'status' => 'active',
            'project_type' => 'fixed-budget',
            'billing_level' => 'project',
            $field => $file,
        ]);
    }

    private function projectContract(UploadedFile $file, string $field)
    {
        return $this->updateProject([$field => $file]);
    }

    private function deliveryReport(UploadedFile $file, string $field)
    {
        $this->assertSame('invoiceTerms.0.delivery_report', $field);

        return $this->updateProject(['invoiceTerms' => [[
            'invoice_date' => '2026-12-01',
            'amount' => 100,
            'status' => 'yet-to-be-created',
            'report_required' => 1,
            'delivery_report' => $file,
        ]]]);
    }

    private function updateProject(array $data)
    {
        $project = $this->project();

        return $this->from('/')->post(route('project.update', $project), $data + [
            'update_section' => 'project_details',
            'name' => $project->name,
            'client_id' => $project->client_id,
            'status' => 'active',
            'project_type' => 'fixed-budget',
            'billing_level' => 'project',
        ]);
    }

    private function project(): Project
    {
        $this->signIn();

        return Project::factory()->create(['client_id' => Client::factory()->create()->id]);
    }

    private function newInvoice(UploadedFile $file, string $field)
    {
        $project = $this->project();
        $country = Country::create(['name' => 'India', 'initials' => 'IN', 'currency' => 'INR']);
        $project->client->addresses()->create(['country_id' => $country->id]);
        $this->createInvoice($project);

        return Invoice::withoutEvents(function () use ($project, $file, $field) {
            return $this->from('/')->post(route('invoice.store'), $this->invoiceData($project) + [$field => $file]);
        });
    }

    private function updatedInvoice(UploadedFile $file, string $field)
    {
        $project = $this->project();
        $this->createInvoice($project);
        $invoice = $this->createInvoice($project);

        return $this->from('/')->post(route('invoice.update', $invoice), $this->invoiceData($project) + [$field => $file]);
    }

    private function createInvoice(Project $project): Invoice
    {
        return Invoice::withoutEvents(function () use ($project) {
            return Invoice::create($this->invoiceData($project) + ['receivable_date' => '2026-12-10', 'invoice_number' => 'EX0010010011226']);
        });
    }

    private function invoiceData(Project $project): array
    {
        return [
            'client_id' => $project->client_id,
            'project_id' => $project->id,
            'billing_level' => 'project',
            'status' => 'sent',
            'currency' => 'USD',
            'amount' => '100',
            'sent_on' => '2026-12-01',
            'due_on' => '2026-12-10',
        ];
    }

    private function oldFinanceInvoice(UploadedFile $file, string $field)
    {
        $this->signIn();

        return $this->from('/')->post(route('invoices.store'), [
            'project_invoice_id' => 1,
            'currency' => 'INR',
            'amount' => 100,
            'sent_on' => '2026-12-01',
            'due_on' => '2026-12-10',
            'comments' => 'Test',
            'billings' => [0],
            'request_from_billing' => 1,
            $field => $file,
        ]);
    }

    private function bookImage(UploadedFile $file, string $field)
    {
        $this->signIn();

        return $this->from('/')->post(route('books.fetchInfo'), ['add_method' => 'from_isbn', 'isbn' => '1', $field => $file]);
    }

    /**
     * No page sends a logo today, so this gives the form request and the service a route of their own.
     */
    private function contractLogo(UploadedFile $file, string $field)
    {
        $client = Client::factory()->create();
        $meta = new ProjectContractMeta();
        $meta->forceFill([
            'client_id' => $client->id,
            'website_url' => 'https://example.com',
            'logo_img' => '',
            'contract_date_for_signing' => '2026-12-01',
            'contract_date_for_effective' => '2026-12-01',
            'contract_expiry_date' => '2026-12-01',
        ])->save();
        Route::middleware('web')->post('/test-contract-logo/{id}', function (ProjectContractRequest $request, $id) {
            return app(ProjectContractService::class)->update($request, $id)->logo_img;
        });
        // The form looks up the website address in DNS. Skip that, so the test does not need a network.
        ValidatorFacade::resolver(function (...$arguments) {
            return new class(...$arguments) extends Validator {
                public function validateActiveUrl($attribute, $value)
                {
                    return true;
                }
            };
        });

        return $this->from('/')->post("/test-contract-logo/{$meta->id}", [
            'client_id' => $client->id,
            'website_url' => 'https://example.com',
            'authority_name' => 'Asha',
            'contract_date_for_signing' => '2026-12-01',
            'contract_date_for_effective' => '2026-12-01',
            'contract_expiry_date' => '2026-12-01',
            $field => $file,
        ]);
    }

    private function file(string $name, string $content): UploadedFile
    {
        $path = $this->storage . '/uploads/' . uniqid('', true);
        File::put($path, $content);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function content(string $extension): string
    {
        switch ($extension) {
            case 'pdf':
                return self::PDF;
            case 'png':
                return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
            case 'xlsx':
                return File::get(public_path('sample-files/resume_excel.xlsx'));
            case 'doc':
                return hex2bin('d0cf11e0a1b11ae1') . str_repeat("\0", 1024);
            case 'docx':
                return $this->zip([
                    '[Content_Types].xml' => self::WORD_PARTS,
                    '_rels/.rels' => '<Relationships/>',
                    'word/document.xml' => '<document/>',
                ]);
        }
    }

    private function zip(array $parts): string
    {
        $path = $this->storage . '/uploads/' . uniqid('', true);
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return File::get($path);
    }

    private function errorsFor($response): array
    {
        $this->assertLessThan(500, $response->getStatusCode(), optional($response->exception)->getMessage() ?: '');
        if ($response->getStatusCode() === 422) {
            return $response->json('errors');
        }
        $errors = session()->get('errors');
        session()->forget('errors');

        return $errors ? $errors->getBag('default')->toArray() : [];
    }

    private function storedFiles(): array
    {
        return array_map('strval', File::allFiles($this->storage . '/storage/app'));
    }
}
