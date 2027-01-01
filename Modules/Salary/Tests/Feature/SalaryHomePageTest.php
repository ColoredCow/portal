<?php

namespace Modules\Salary\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\User\Entities\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SalaryHomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMix();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @test */
    public function it_links_to_the_salary_settings()
    {
        $this->signInWith(['employee_salary.view', 'employee_salary_settings.view']);

        $this->get(route('salary.index'))
            ->assertOk()
            ->assertSee(route('salary.settings'));
    }

    /** @test */
    public function it_hides_the_settings_link_without_the_settings_permission()
    {
        $this->signInWith(['employee_salary.view', 'library_books.view', 'weeklydoses.view']);

        $this->get(route('salary.index'))
            ->assertOk()
            ->assertDontSee(route('salary.settings'));
    }

    private function signInWith(array $permissions)
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->be($user);
    }
}
