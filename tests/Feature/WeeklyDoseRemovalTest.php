<?php

namespace Tests\Feature;

use DropWeeklyDosesTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\User\Entities\User;
use RemoveWeeklyDosePermission;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WeeklyDoseRemovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMix();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @test */
    public function the_weekly_dose_page_is_gone()
    {
        $this->signInWith(['weeklydoses.view']);

        $this->get('/knowledgecafe/weeklydoses')->assertNotFound();
    }

    /** @test */
    public function nobody_can_post_a_weekly_dose_through_the_api()
    {
        $this->postJson('/api/knowledgecafe/weeklydoses', [
            'description' => 'An article',
            'url' => 'https://example.com/article',
            'recommended_by' => 'Someone',
        ])->assertNotFound();
    }

    /** @test */
    public function the_knowledge_cafe_landing_page_is_gone()
    {
        $this->signInWith([]);

        $this->get('/knowledgecafe')->assertNotFound();
    }

    /** @test */
    public function the_knowledge_cafe_menu_only_links_to_the_library()
    {
        $this->signInWith(['weeklydoses.view', 'library_books.view', 'employee_salary.view', 'employee_salary_settings.view']);

        $this->get(route('salary.settings'))
            ->assertOk()
            ->assertSee('KnowledgeCafe')
            ->assertSee(route('books.index'))
            ->assertDontSee('WeeklyDose');
    }

    /** @test */
    public function a_fresh_database_has_no_weekly_doses_table()
    {
        $this->assertFalse(Schema::hasTable('weekly_doses'));
    }

    /** @test */
    public function rolling_back_the_table_migration_recreates_an_empty_table()
    {
        $migration = $this->migration('2027_01_01_130100_drop_weekly_doses_table', DropWeeklyDosesTable::class);

        $migration->down();
        $this->assertTrue(Schema::hasColumns('weekly_doses', ['id', 'description', 'url', 'recommended_by', 'created_at', 'updated_at']));

        $migration->up();
        $this->assertFalse(Schema::hasTable('weekly_doses'));
    }

    /** @test */
    public function the_permission_migration_deletes_only_the_weekly_dose_permission()
    {
        $employee = Role::findOrCreate('employee', 'web');
        foreach (['weeklydoses.view', 'library_books.view'] as $permission) {
            $employee->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        $this->permissionMigration()->up();

        $this->assertSame(0, Permission::where('name', 'weeklydoses.view')->count());
        $this->assertSame(['library_books.view'], $employee->fresh()->permissions->pluck('name')->all());
    }

    /** @test */
    public function rolling_back_the_permission_migration_gives_it_back_to_admin_and_employee()
    {
        $roles = collect(['admin', 'employee', 'intern'])->map(function ($name) {
            return Role::findOrCreate($name, 'web');
        });

        $this->permissionMigration()->down();

        $this->assertSame(
            ['admin', 'employee'],
            $roles->filter(function ($role) {
                return $role->fresh()->hasPermissionTo('weeklydoses.view');
            })->pluck('name')->all()
        );
    }

    private function signInWith(array $permissions)
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->be($user);
    }

    private function permissionMigration()
    {
        return $this->migration('2027_01_01_130000_remove_weekly_dose_permission', RemoveWeeklyDosePermission::class);
    }

    private function migration($file, $class)
    {
        require_once database_path("migrations/{$file}.php");

        return new $class();
    }
}
