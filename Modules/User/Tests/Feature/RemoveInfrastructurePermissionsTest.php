<?php

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\User\Entities\User;
use RemoveInfrastructurePermissions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RemoveInfrastructurePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMix();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @test */
    public function it_deletes_only_the_infrastructure_permissions()
    {
        $admin = Role::findOrCreate('admin', 'web');
        foreach (['infrastructure.billings.view', 'infrastructure.ec2-instances.delete', 'projects.view'] as $permission) {
            $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        $this->migration()->up();

        $this->assertSame(0, Permission::where('name', 'like', 'infrastructure.%')->count());
        $this->assertSame(['projects.view'], $admin->fresh()->permissions->pluck('name')->all());
    }

    /** @test */
    public function it_clears_the_cached_permissions()
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('infrastructure.billings.view', 'web'));
        $this->assertTrue($user->can('infrastructure.billings.view'));

        $this->migration()->up();

        $this->assertFalse($user->fresh()->can('infrastructure.billings.view'));
        $this->assertNotContains(
            'infrastructure.billings.view',
            app(PermissionRegistrar::class)->getPermissions()->pluck('name')->all()
        );
    }

    /** @test */
    public function it_gives_the_permissions_back_to_admin_on_rollback()
    {
        $admin = Role::findOrCreate('admin', 'web');

        $this->migration()->down();

        $this->assertSame(12, $admin->fresh()->permissions()->where('name', 'like', 'infrastructure.%')->count());
    }

    /** @test */
    public function the_home_page_opens_for_a_super_admin_without_the_infrastructure_menu()
    {
        Role::findOrCreate('super-admin', 'web');
        $this->signIn('super-admin');

        $this->get('/home')
            ->assertOk()
            ->assertSee('User Management')
            ->assertDontSee('infrastructure');
    }

    private function migration()
    {
        require_once module_path('User', 'Database/Migrations/2027_01_01_120000_remove_infrastructure_permissions.php');

        return new RemoveInfrastructurePermissions();
    }
}
