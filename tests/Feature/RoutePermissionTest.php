<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Client\Entities\Client;
use Modules\HR\Entities\Employee;
use Modules\User\Entities\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Every page behind the sign-in needs a permission check.
 * A new route without one must either get a check or join one of these lists.
 * The lists name each method, so a new method in a listed controller is not skipped.
 */
class RoutePermissionTest extends TestCase
{
    use RefreshDatabase;

    /** Pages for everyone who signs in: home, own profile, own settings, library and knowledge cafe. */
    private const OPEN_TO_ALL_STAFF = [
        'HomeController@index',
        'KnowledgeCafe\KnowledgeCafeController@index',
        'KnowledgeCafe\Library\BookCommentController@store',
        'KnowledgeCafe\Library\BookController@addToUserWishList',
        'KnowledgeCafe\Library\BookController@bookAMonthIndex',
        'KnowledgeCafe\Library\BookController@disableSuggestion',
        'KnowledgeCafe\Library\BookController@enableSuggestion',
        'KnowledgeCafe\Library\BookController@fetchBookInfo',
        'KnowledgeCafe\Library\BookController@markAsBorrowed',
        'KnowledgeCafe\Library\BookController@markBook',
        'KnowledgeCafe\Library\BookController@putBackToLibrary',
        'KnowledgeCafe\Library\BookController@removeFromUserWishList',
        'KnowledgeCafe\Library\BookController@selectBookForCurrentMonth',
        'KnowledgeCafe\Library\BookController@unselectBookFromCurrentMonth',
        'KnowledgeCafe\WeeklyDoseController@index',
        'UserBookController@booksInWishlist',
        'UserBookController@index',
        'UserController@projects',
        'UserController@syncWithGSuite',
        'User\ProfileController@index',
        'User\UserSettingsController@index',
        'User\UserSettingsController@update',
        'AppointmentSlots\AppointmentSlotsController@index',
        'AppointmentSlots\AppointmentSlotsController@update',
    ];

    /** The controller method checks the permission, because the rule depends on the record or the policy. */
    private const CHECKED_IN_THE_METHOD = [
        'Finance\ReportsController@index',
        'HR\Applications\VolunteerApplicationController@edit',
        'HR\Applications\VolunteerApplicationController@viewOfferLetter',
        'Settings\HRController@index',
        'Settings\HRController@update',
        'Settings\NDAAgreementController@index',
        'Settings\PermissionController@index',
        'Settings\PermissionController@updateRolePermissions',
        'Settings\PermissionController@updateUserRoles',
        'Settings\SettingController@index',
        'UserController@syncAllWithGSuite',
        'AppointmentSlots\UserAppointmentSlotsController@destroy',
        'AppointmentSlots\UserAppointmentSlotsController@show',
        'AppointmentSlots\UserAppointmentSlotsController@store',
        'AppointmentSlots\UserAppointmentSlotsController@update',
        'Client\ClientController@create',
        'Client\ClientController@edit',
        'Client\ClientController@index',
        'Client\ClientController@showPdf',
        'Client\ClientController@store',
        'Client\ClientController@update',
        'HR\EmployeeController@index',
        'HR\EmployeeController@listPayroll',
        'HR\EmployeeController@reports',
        'HR\EvaluationController@show',
        'HR\EvaluationController@update',
        'HR\Recruitment\ApplicantController@show',
        'HR\Recruitment\InternshipApplicationController@edit',
        'HR\Recruitment\InternshipApplicationController@viewOfferLetter',
        'HR\Recruitment\JobApplicationController@edit',
        'HR\Recruitment\JobApplicationController@markInterviewFinished',
        'HR\Recruitment\JobApplicationController@viewOfferLetter',
        'HR\Recruitment\JobController@editDesiredResumeReasons',
        'HR\Recruitment\JobController@storeResponse',
        'HR\Recruitment\JobController@unflagDesiredResume',
        'HR\Universities\ReportController@index',
        'Infrastructure\InfrastructureController@getBillingDetails',
        'Infrastructure\InfrastructureController@getInstances',
        'Infrastructure\InfrastructureController@getS3Buckets',
        'Invoice\InvoiceController@generateInvoice',
        'Invoice\InvoiceController@getInvoiceFile',
        'Invoice\InvoiceController@invoiceDetails',
        'Invoice\InvoiceController@monthlyGstTaxReportExport',
        'Invoice\InvoiceController@sendInvoice',
        'Invoice\InvoiceController@sendReminderEmail',
        'Invoice\InvoiceController@taxReport',
        'Invoice\InvoiceController@taxReportExport',
        'Invoice\InvoiceController@yearlyInvoiceReport',
        'Invoice\InvoiceController@yearlyInvoiceReportExport',
        'Project\ProjectController@manageStage',
        'Project\ProjectController@showDeliveryReport',
        'Project\ProjectController@showPdf',
        'Report\ProfitAndLossReportController@detailed',
        'Report\ProfitAndLossReportController@index',
        'Report\ProfitAndLossReportController@profitAndLossReportExport',
        'Report\UserReportController@getFteData',
        'Salary\SalaryController@employee',
        'User\ProfileController@update',
        'User\RolesController@addRole',
        'User\RolesController@deleteRole',
        'User\UserController@destroy',
        'User\UserController@index',
        'User\UserController@updateUserRoles',
    ];

    public function test_every_page_behind_the_sign_in_has_a_permission_check()
    {
        $unchecked = $this->signedInRoutes()->reject(function ($route) {
            return $this->hasPermissionCheck($route)
                || in_array($this->actionName($route), self::OPEN_TO_ALL_STAFF)
                || in_array($this->actionName($route), self::CHECKED_IN_THE_METHOD);
        })->map(function ($route) {
            return $route->uri() . ' ' . $this->actionName($route);
        });

        $this->assertSame([], $unchecked->values()->all());
    }

    public function test_pages_that_check_in_the_method_refuse_a_person_without_a_role()
    {
        $this->createPermissions();
        $this->signIn();

        $pages = $this->signedInRoutes()->filter(function ($route) {
            return in_array('GET', $route->methods())
                && ! Str::contains($route->uri(), '{')
                && in_array($this->actionName($route), self::CHECKED_IN_THE_METHOD);
        })->map(function ($route) {
            return $route->uri();
        })->diff(['hr/recruitment/finishinterview']); // needs an interview round, see ApplicationAccessTest

        $this->assertGreaterThan(20, $pages->count());
        foreach ($pages as $uri) {
            $this->assertSame(403, $this->get($uri)->status(), $uri);
        }
    }

    public function test_pages_of_one_record_refuse_a_person_without_a_role()
    {
        $this->createPermissions();
        $person = User::factory()->create();
        $client = Client::factory()->create(['key_account_manager_id' => $person->id]); // the account manager may open the client
        $employee = Employee::factory()->create(['user_id' => $person->id]);
        $role = Role::findOrCreate('book-manager');
        $this->signIn();

        foreach ([
            ['GET', "/client/{$client->id}/edit"],
            ['GET', "/salary/employee/{$employee->id}"],
            ['GET', "/report/get-fte-report/{$person->id}"],
            ['DELETE', "/user/{$person->id}/delete"],
            ['DELETE', "/user/delete-roles/{$role->id}"],
        ] as [$method, $uri]) {
            $this->assertSame(403, $this->call($method, $uri)->status(), "{$method} {$uri}");
        }
    }

    /** The policies ask for these by name, and a name that is missing gives an error instead of a refusal. */
    private function createPermissions(): void
    {
        foreach ([
            'finance_reports.view', 'finance_invoices.view', 'hr_employees.view', 'hr_universities_reports.view', 'employee_salary.view',
            'infrastructure.backups.view', 'infrastructure.ec2-instances.view', 'infrastructure.billings.view',
        ] as $permission) {
            Permission::findOrCreate($permission);
        }
    }

    private function signedInRoutes()
    {
        return collect(Route::getRoutes()->getRoutes())->filter(function ($route) {
            $controller = Str::before($route->getActionName(), '@');
            $method = Str::after($route->getActionName(), '@');

            // Some old routes point to a controller or a method that is gone.
            return $route->getActionName() !== 'Closure'
                && class_exists($controller)
                && method_exists($controller, $method)
                && in_array('auth', $route->gatherMiddleware());
        });
    }

    private function hasPermissionCheck($route): bool
    {
        return collect($route->gatherMiddleware())->contains(function ($middleware) {
            return is_string($middleware) && Str::startsWith($middleware, ['can:', 'permission:']);
        });
    }

    private function actionName($route): string
    {
        return str_replace(['Modules\\', 'App\\Http\\Controllers\\', 'Http\\Controllers\\'], '', $route->getActionName());
    }
}
