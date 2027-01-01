<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Every page behind the sign-in needs a permission check.
 * A new route without one must either get a check or join one of these lists.
 */
class RoutePermissionTest extends TestCase
{
    /** Pages for everyone who signs in: home, own profile, own settings, library and knowledge cafe. */
    private const OPEN_TO_ALL_STAFF = [
        'HomeController@index',
        'KnowledgeCafe\KnowledgeCafeController@index',
        'KnowledgeCafe\Library\BookCommentController@store',
        'KnowledgeCafe\Library\BookController@*',
        'KnowledgeCafe\WeeklyDoseController@index',
        'UserBookController@*',
        'UserController@projects',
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
        'Settings\HRController@*',
        'Settings\NDAAgreementController@index',
        'Settings\PermissionController@*',
        'Settings\SettingController@index',
        'UserController@syncWithGSuite',
        'UserController@syncAllWithGSuite',
        'AppointmentSlots\UserAppointmentSlotsController@*',
        'Client\ClientController@*',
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
        'Infrastructure\InfrastructureController@*',
        'Invoice\InvoiceController@*',
        'Project\ProjectController@manageStage',
        'Project\ProjectController@showDeliveryReport',
        'Project\ProjectController@showPdf',
        'Report\ProfitAndLossReportController@*',
        'Report\UserReportController@getFteData',
        'Salary\SalaryController@employee',
        'User\ProfileController@update',
        'User\RolesController@addRole',
        'User\RolesController@deleteRole',
        'User\UserController@*',
    ];

    public function test_every_page_behind_the_sign_in_has_a_permission_check()
    {
        $unchecked = $this->signedInRoutes()->reject(function ($route) {
            return $this->hasPermissionCheck($route)
                || Str::is(self::OPEN_TO_ALL_STAFF, $this->actionName($route))
                || Str::is(self::CHECKED_IN_THE_METHOD, $this->actionName($route));
        })->map(function ($route) {
            return $route->uri() . ' ' . $this->actionName($route);
        });

        $this->assertSame([], $unchecked->values()->all());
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
