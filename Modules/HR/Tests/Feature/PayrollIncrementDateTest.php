<?php

namespace Modules\HR\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HR\Entities\Employee;
use Modules\Salary\Entities\EmployeeSalary;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PayrollIncrementDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-15 15:00:00');
        Role::findOrCreate('super-admin');
        $this->signIn('super-admin');
    }

    public function test_a_salary_that_starts_today_shows_zero_days()
    {
        $this->createSalaryStartingOn('2027-01-15');

        $this->get(route('payroll', ['status' => 'current']))->assertOk()->assertSee('2027-01-15 (0 days)');
    }

    public function test_an_older_salary_shows_the_months_and_days_since_it_started()
    {
        $this->createSalaryStartingOn('2026-10-10');

        $this->get(route('payroll', ['status' => 'current']))->assertOk()->assertSee('2026-10-10 ( 3 months and 5 days )');
    }

    private function createSalaryStartingOn($date)
    {
        $employee = Employee::factory()->create(['payroll_type' => 'contractor']);
        EmployeeSalary::create([
            'employee_id' => $employee->id,
            'salary_type' => config('salary.type.contractor_fee.slug'),
            'monthly_fee' => 50000,
            'commencement_date' => $date,
        ]);
    }
}
