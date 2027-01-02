<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ScreenAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('book-manager')->givePermissionTo([
            Permission::findOrCreate('library_books.view'),
            Permission::findOrCreate('library_books.create'),
        ]);
    }

    #[DataProvider('screens')]
    public function test_a_screen_opens_only_with_its_permission(string $uri, array $permissions)
    {
        $this->signIn()->get($uri)->assertForbidden();
        $this->signIn('book-manager')->get($uri)->assertForbidden();

        foreach ($permissions as $permission) {
            $this->signInWithPermissions([$permission])->get($uri)->assertOk();
        }
    }

    /**
     * Any one entry of $permissions is enough. An entry that is a list needs all its permissions together.
     */
    #[DataProvider('actions')]
    public function test_an_action_runs_only_with_its_permission(string $method, string $uri, array $permissions)
    {
        $this->replaceActionButKeepItsChecks($method, $uri);

        $this->signIn()->call($method, $uri)->assertForbidden();
        $this->signIn('book-manager')->call($method, $uri)->assertForbidden();

        foreach ($permissions as $permission) {
            $this->signInWithPermissions((array) $permission)->call($method, $uri)->assertOk()->assertSee('action ran');
        }
    }

    public function test_pages_for_all_staff_open_without_a_role()
    {
        $this->signIn();

        foreach (['/home', '/user/profile', '/user/user-settings', '/user/read-books', '/user/wishlist-books'] as $uri) {
            $this->assertSame(200, $this->get($uri)->status(), $uri);
        }
    }

    public function test_a_book_manager_opens_the_library()
    {
        $this->signIn('book-manager')->get('/knowledgecafe/library/books')->assertOk();
    }

    public static function screens(): array
    {
        $financeReports = ['finance_reports.view', 'finance_invoices.view'];
        $settings = ['hr_settings.view', 'nda_settings.view', 'finance_invoices_settings.view'];

        return self::nameByUri([
            ['/report', ['report.view', 'sales_reports.view']],
            ['/report/get-codetrek-report', ['codetrek.view']],
            ['/report/finance/dashboard', $financeReports],
            ['/report/finance/revenue-by-client', $financeReports],
            ['/report/finance/revenue-by-client/dashboard/client-wise', $financeReports],
            ['/report/finance/revenue-by-client/detailed', $financeReports],
            ['/report/finance/revenue-by-client/client-revenue-report-export?year=2026', $financeReports],
            ['/report/finance/monthly-sales-register/export', $financeReports],
            ['/report/finance/project-contract-list', $financeReports],
            ['/report/finance/profit-and-loss', ['finance_reports.view']],
            ['/report/finance/profit-and-loss/profit-and-loss-report-export?year=2026', ['finance_reports.view']],
            ['/finance/employee-loan', ['employee_loan.view']],
            ['/finance/employee-loan/create', ['employee_loan.create']],
            ['/finance/payments', ['finance_invoices.view']],
            ['/finance/payments/create', ['finance_invoices.create']],
            ['/payment', ['finance_invoices.view']],
            ['/payment-setting', ['finance_invoices_settings.view']],
            ['/salary-settings', ['employee_salary_settings.view']],
            ['/projectcontract', ['finance_invoices.view']],
            ['/projectcontract/viewForm', ['finance_invoices.create']],
            ['/prospect', ['prospect.view']],
            ['/prospect/create', ['prospect.create']],
            ['/legaldocument', ['nda_settings.view']],
            ['/legaldocument/nda/templates', ['nda_settings.view']],
            ['/legaldocument/nda/template/create', ['nda_settings.create']],
            ['/salesautomation', ['sales_automation.view']],
            ['/salesautomation/sales-area', ['sales_automation.view']],
            ['/salesautomation/sales-characteristic', ['sales_automation.view']],
            ['/salesautomation/sales-characteristic/create', ['sales_automation.create']],
            ['/codetrek', ['codetrek.view']],
            ['/effort-tracking/task', ['projects.view']],
            ['/settings', $settings],
            ['/settings/config-variables', $settings],
            ['/settings/bank-details', $settings],
            ['/settings/bank-details/create', ['hr_settings.update', 'nda_settings.update', 'finance_invoices_settings.update']],
            ['/settings/invoice-template', ['finance_invoices_settings.view']],
            ['/client/settings', $settings],
            ['/user/get-roles', ['user_management.view']],
            ['/hr-new/hiring', ['hr_recruitment_applications.view']],
            ['/hr-new/evaluation/segments', ['hr_recruitment_applications.view']],
            ['/hr/tags', ['hr_settings.view']],
            ['/hr/resources', ['hr_recruitment_applications.view']],
            ['/hr/recruitment/job', ['hr_recruitment_applications.view']],
            ['/hr/recruitment/internship', ['hr_recruitment_applications.view']],
            ['/hr/recruitment/interviewsIndex', ['hr_recruitment_applications.view']],
            ['/hr/recruitment/reports', ['hr_recruitment_reports.view']],
            ['/hr/recruitment/reportsCard', ['hr_recruitment_reports.view']],
            ['/hr/recruitment/Dailyapplicationcount', ['hr_recruitment_reports.view']],
            ['/hr/recruitment/rejected-applications', ['hr_recruitment_reports.view']],
            ['/hr/recruitment/applications/jobWiseApplicatonReport', ['hr_recruitment_reports.view']],
            ['/hr/recruitment/campaigns', ['hr_recruitment_campaigns.view']],
            ['/hr/applications/volunteer', ['hr_volunteers_applications.view']],
            ['/hr/volunteers/reports', ['hr_volunteers_reports.view']],
            ['/hr/volunteers/campaigns', ['hr_volunteers_campaigns.view']],
            ['/hr/complete', ['hr_job_requisition.view']],
        ]);
    }

    public static function actions(): array
    {
        $financeReports = ['finance_reports.view', 'finance_invoices.view'];
        $universities = ['hr_universities.update'];
        $applications = ['hr_recruitment_applications.update', 'hr_volunteers_applications.update'];
        $salary = ['employee_salary.create', 'employee_salary.update'];
        $settings = ['hr_settings.update', 'nda_settings.update', 'finance_invoices_settings.update'];

        return self::nameByUri([
            ['POST', '/report', ['report.edit']],
            ['GET', '/report/edit/1', ['report.edit']],
            ['GET', '/report/show/1', ['report.view', 'sales_reports.view']],
            ['GET', '/report/delete/1', ['report.edit']],
            ['POST', '/report/update/1', ['report.edit']],
            ['GET', '/report/finance/get-report-data', $financeReports],
            ['GET', '/report/finance/monthly-sales-register', $financeReports],
            ['POST', '/finance/employee-loan', ['employee_loan.create']],
            ['GET', '/finance/employee-loan/1/edit', ['employee_loan.update']],
            ['PUT', '/finance/employee-loan/1', ['employee_loan.update']],
            ['DELETE', '/finance/employee-loan/1', ['employee_loan.delete']],
            ['GET', '/invoice/dashboard', ['finance_invoices.view']],
            ['POST', '/finance/payments', ['finance_invoices.create']],
            ['GET', '/finance/payments/1/edit', ['finance_invoices.update']],
            ['PUT', '/finance/payments/1', ['finance_invoices.update']],
            ['GET', '/finance/invoices/download/2026/01/invoice.pdf', ['finance_invoices.view']],
            ['GET', '/clients/1/get-projects', ['clients.view', 'finance_invoices.view']],
            ['POST', '/projects/1/add-employee', ['projects.update']],
            ['POST', '/projects/1/remove-employee', ['projects.update']],
            ['GET', '/projects/project-resource', ['projects.view']],
            ['POST', '/projects/project-fte-export', ['projects.view']],
            ['POST', '/payment-setting', ['finance_invoices_settings.update']],
            ['POST', '/salary/employee/store/1', $salary],
            ['POST', '/salary/contractor/store/1', $salary],
            ['POST', '/salary/1/generate-appraisal-letter', $salary],
            ['POST', '/salary-settings/update', ['employee_salary_settings.update']],
            ['POST', '/hr/payroll-download', ['employee_salary.view']],
            ['POST', '/finance/payroll-list-mail', ['employee_salary.view']],
            ['POST', '/projectcontract/store', ['finance_invoices.create']],
            ['GET', '/projectcontract/viewContract/1', ['finance_invoices.view']],
            ['GET', '/projectcontract/edit/1', ['finance_invoices.update']],
            ['POST', '/projectcontract/update', ['finance_invoices.update']],
            ['POST', '/projectcontract/send-review', ['finance_invoices.update']],
            ['POST', '/projectcontract/send-finance-review', ['finance_invoices.update']],
            ['GET', '/projectcontract/internal-response/1', ['finance_invoices.update']],
            ['GET', '/projectcontract/delete/1', ['finance_invoices.delete']],
            ['GET', '/prospect/1/show', ['prospect.view']],
            ['POST', '/prospect/store', ['prospect.create']],
            ['GET', '/prospect/1/edit', ['prospect.update']],
            ['PUT', '/prospect/1/update', ['prospect.update']],
            ['PUT', '/prospect/1/comment/update', ['prospect.update']],
            ['PUT', '/prospect/1/insights/update', ['prospect.update']],
            ['GET', '/legaldocument/nda', ['nda_settings.view']],
            ['GET', '/legaldocument/nda/template/1', ['nda_settings.view']],
            ['POST', '/legaldocument/nda/template/create', ['nda_settings.create']],
            ['POST', '/legaldocument/nda/template/1/update', ['nda_settings.update']],
            ['POST', '/salesautomation/sales-area', ['sales_automation.create']],
            ['GET', '/salesautomation/sales-area/1/edit', ['sales_automation.update']],
            ['PUT', '/salesautomation/sales-area/1', ['sales_automation.update']],
            ['DELETE', '/salesautomation/sales-area/1', ['sales_automation.delete']],
            ['POST', '/salesautomation/sales-characteristic', ['sales_automation.create']],
            ['GET', '/salesautomation/sales-characteristic/1/edit', ['sales_automation.update']],
            ['PUT', '/salesautomation/sales-characteristic/1', ['sales_automation.update']],
            ['DELETE', '/salesautomation/sales-characteristic/1', ['sales_automation.delete']],
            ['POST', '/codetrek', [['codetrek.view', 'codetrek_applicant.create']]],
            ['POST', '/codetrek/store-feedback', [['codetrek.view', 'codetrek_applicant.update']]],
            ['GET', '/codetrek/get-codetrek-applicant-feedback/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['GET', '/codetrek/edit/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['POST', '/codetrek/edit/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['DELETE', '/codetrek/delete/1', [['codetrek.view', 'codetrek_applicant.delete']]],
            ['GET', '/codetrek/evaluate/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['POST', '/codetrek/action/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['POST', '/codetrek/update-feedback/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['POST', '/codetrek/update-Status/1', [['codetrek.view', 'codetrek_applicant.update']]],
            ['GET', '/effort-tracking/task/1', ['projects.view']],
            ['POST', '/effort-tracking/task', ['projects.view']],
            ['PUT', '/effort-tracking/task/1', ['projects.view']],
            ['DELETE', '/effort-tracking/task/1', ['projects.view']],
            ['GET', '/effort-tracking/project/1', ['projects.view']],
            ['POST', '/settings/config-variables', $settings],
            ['POST', '/settings/bank-details', $settings],
            ['POST', '/settings/bank-details/1', $settings],
            ['POST', '/settings/invoice-template', ['finance_invoices_settings.update']],
            ['POST', '/client/create/country', ['clients.view']],
            ['POST', '/client/1/edit', $settings],
            ['POST', '/client/delete/1', $settings],
            ['POST', '/user/add-staff-type', ['user_management.update']],
            ['GET', '/hr-new/evaluation/segment/1/parameters', ['hr_recruitment_applications.view']],
            ['POST', '/hr-new/evaluation/segment', ['hr_recruitment_applications.create']],
            ['POST', '/hr-new/evaluation/segment/1/update', ['hr_recruitment_applications.update']],
            ['POST', '/hr-new/evaluation/segment/1/delete', ['hr_recruitment_applications.delete']],
            ['POST', '/hr-new/evaluation/1/parameter/create', ['hr_recruitment_applications.create']],
            ['POST', '/hr-new/evaluation/segment/1/parameter/1/update', ['hr_recruitment_applications.update']],
            ['POST', '/hr-new/evaluation/segment/1/parameter/1/update-parent', ['hr_recruitment_applications.update']],
            ['POST', '/hr/tags', ['hr_settings.create']],
            ['GET', '/hr/tags/1/edit', ['hr_settings.update']],
            ['PUT', '/hr/tags/1', ['hr_settings.update']],
            ['DELETE', '/hr/tags/1', ['hr_settings.delete']],
            ['GET', '/hr/resources/1/show', ['hr_recruitment_applications.view']],
            ['POST', '/hr/category/store', ['hr_recruitment_applications.create']],
            ['POST', '/hr/resources/create', ['hr_recruitment_applications.create']],
            ['PUT', '/hr/resources/update/1', ['hr_recruitment_applications.update']],
            ['POST', '/hr/resources/destroy/1', ['hr_recruitment_applications.delete']],
            ['POST', '/hr/channel/create', ['hr_recruitment_applications.create']],
            ['POST', '/hr/recruitment/reports', ['hr_recruitment_reports.view']],
            ['POST', '/hr/recruitment/store', ['hr_recruitment_jobs.create']],
            ['GET', '/hr/recruitment/applicant/create', ['hr_recruitment_applications.create']],
            ['POST', '/hr/recruitment/applicant', ['hr_recruitment_applications.create']],
            ['POST', '/hr/recruitment/excel-import', ['hr_recruitment_applications.create']],
            ['GET', '/hr/recruitment/desired-resume/engineer/1', ['hr_recruitment_applications.view']],
            ['POST', '/hr/recruitment/1/update-university', $applications],
            ['PUT', '/hr/recruitment/job/1', $applications],
            ['POST', '/hr/recruitment/teaminteraction', $applications],
            ['GET', '/hr/recruitment/onHoldEmail', $applications],
            ['PUT', '/hr/recruitment/rounds/1', ['hr_recruitment_applications.update', 'hr_settings.update', 'nda_settings.update']],
            ['POST', '/hr/universities/contacts', $universities],
            ['PUT', '/hr/universities/contacts/1', $universities],
            ['DELETE', '/hr/universities/contacts/1', $universities],
            ['POST', '/hr/universities/aliases', $universities],
            ['PUT', '/hr/universities/aliases/1', $universities],
            ['DELETE', '/hr/universities/aliases/1', $universities],
            ['GET', '/hr/universities/1/reports/show', ['hr_universities_reports.view']],
            ['GET', '/hr/completed/change-status/1', ['hr_job_requisition.update']],
            ['GET', '/hr/pending/1', ['hr_job_requisition.update']],
            ['POST', '/hr/details', ['hr_job_requisition.update']],
            ['POST', '/hr/store', ['hr_job_designation.create']],
            ['GET', '/hr/employee-review-details/1', ['hr_employees.view']],
            ['POST', '/hr/employee-review-details', ['hr_employees.update']],
            ['GET', '/hr/fte-handler/1', ['hr_employees.view']],
            ['POST', '/hr/update-reviewers/1', ['hr_employees.update']],
        ]);
    }

    /**
     * The checks in front of the action are under test here, so the action itself does not need any records.
     */
    private function replaceActionButKeepItsChecks(string $method, string $uri): void
    {
        $route = Route::getRoutes()->match(request()->create($uri, $method));
        $route->gatherMiddleware();
        $route->uses(function () {
            return 'action ran';
        });
    }

    private static function nameByUri(array $cases): array
    {
        $names = array_map(function ($case) {
            return is_array($case[1]) ? $case[0] : $case[0] . ' ' . $case[1];
        }, $cases);

        return array_combine($names, $cases);
    }
}
