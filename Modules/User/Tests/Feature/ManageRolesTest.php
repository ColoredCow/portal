<?php

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\User\Entities\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ManageRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('intern', 'web');
        foreach (['user_management.update', 'user_role_management.delete', 'settings.update', 'finance_invoices.view'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    /** @test */
    public function it_saves_the_roles_of_a_user()
    {
        $this->signInWith('user_management.update');
        $user = User::factory()->create();

        $this->putJson(route('user.update-roles'), ['user_id' => $user->id, 'roles' => $this->internRoleFromThePage()])
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('intern'));
    }

    /** @test */
    public function it_refuses_role_changes_without_the_permission()
    {
        $this->signInWith(null);
        $user = auth()->user();

        $this->putJson(route('user.update-roles'), ['user_id' => $user->id, 'roles' => $this->internRoleFromThePage()])
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasRole('intern'));
    }

    /** @test */
    public function it_refuses_to_add_a_role_without_the_permission()
    {
        $this->signInWith(null);

        $this->postJson('/user/add-roles', ['name' => 'helper', 'guard_name' => 'web', 'description' => 'Helper'])->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'helper']);
    }

    /** @test */
    public function it_deletes_a_role()
    {
        $this->signInWith('user_role_management.delete');

        $this->deleteJson(route('roles.delete', Role::findByName('intern')->id))->assertSuccessful();

        $this->assertDatabaseMissing('roles', ['name' => 'intern']);
    }

    /** @test */
    public function it_refuses_to_delete_a_role_without_the_permission()
    {
        $this->signInWith(null);

        $this->deleteJson(route('roles.delete', Role::findByName('intern')->id))->assertForbidden();

        $this->assertDatabaseHas('roles', ['name' => 'intern']);
    }

    /** @test */
    public function it_saves_the_roles_of_a_user_from_the_settings_page()
    {
        $this->signInWith('settings.update');
        $user = User::factory()->create();

        $this->putJson(route('permissions.module.update', $user->id), ['userID' => $user->id, 'roles' => $this->internRoleFromThePage()])
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('intern'));
    }

    /** @test */
    public function it_saves_the_permissions_of_a_role()
    {
        $this->signInWith('settings.update');
        $role = Role::findByName('intern');
        $permission = Permission::findByName('finance_invoices.view');

        $this->putJson(route('permissions.module.update-role', $role->id), [
            'roleID' => $role->id,
            'permissions' => [['name' => $permission->name, 'id' => (string) $permission->id]],
        ])->assertSuccessful();

        $this->assertTrue($role->fresh()->hasPermissionTo('finance_invoices.view'));
    }

    private function signInWith(?string $permission): void
    {
        $user = User::factory()->create();
        if ($permission) {
            $user->givePermissionTo($permission);
        }
        $this->be($user);
    }

    /**
     * The page reads the id from a checkbox, so it arrives as text.
     */
    private function internRoleFromThePage(): array
    {
        $role = Role::findByName('intern');

        return [['name' => $role->name, 'id' => (string) $role->id, 'label' => $role->label]];
    }
}
