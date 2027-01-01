<?php

namespace Modules\HR\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\HR\Entities\Employee;
use Modules\User\Entities\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EmployeeAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['employees', 'employee-basic-details', 'hr-details', 'financial-details', 'workhistory'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Permission::findOrCreate('hr_employees.view');
    }

    public function test_people_cannot_open_the_page_of_a_colleague()
    {
        $colleague = $this->employeeOf(User::factory()->create());
        $this->signIn();

        foreach (self::PAGES as $page) {
            $this->assertSame(403, $this->get("/hr/{$page}/{$colleague->id}")->status(), $page);
        }
    }

    public function test_people_keep_access_to_their_own_page()
    {
        $this->signIn();
        $employee = $this->employeeOf(auth()->user());

        foreach (self::PAGES as $page) {
            $this->assertNotSame(403, $this->get("/hr/{$page}/{$employee->id}")->status(), $page);
        }
    }

    public function test_hr_opens_the_page_of_any_employee()
    {
        $colleague = $this->employeeOf(User::factory()->create());
        $this->signInWithPermissions(['hr_employees.view']);

        foreach (self::PAGES as $page) {
            $this->assertNotSame(403, $this->get("/hr/{$page}/{$colleague->id}")->status(), $page);
        }
    }

    private function employeeOf(User $user): Employee
    {
        return Employee::firstOrCreate(['user_id' => $user->id], ['name' => $user->name]);
    }
}
