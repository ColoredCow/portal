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

    /** The names that the old Infrastructure seeder created. */
    private const PERMISSIONS = [
        'infrastructure.backups.create',
        'infrastructure.backups.delete',
        'infrastructure.backups.update',
        'infrastructure.backups.view',
        'infrastructure.billings.create',
        'infrastructure.billings.delete',
        'infrastructure.billings.update',
        'infrastructure.billings.view',
        'infrastructure.ec2-instances.create',
        'infrastructure.ec2-instances.delete',
        'infrastructure.ec2-instances.update',
        'infrastructure.ec2-instances.view',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_it_deletes_only_the_infrastructure_permissions()
    {
        $admin = Role::findOrCreate('admin', 'web');
        foreach (array_merge(self::PERMISSIONS, ['clients.view', 'projects.view']) as $permission) {
            $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $otherPermissions = Permission::whereNotIn('name', self::PERMISSIONS)->orderBy('id')->pluck('name')->all();

        $this->migration()->up();

        $this->assertSame($otherPermissions, Permission::orderBy('id')->pluck('name')->all());
        $this->assertSame(['clients.view', 'projects.view'], $admin->fresh()->permissions->pluck('name')->sort()->values()->all());
    }

    public function test_it_clears_the_cached_permissions()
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

    public function test_it_gives_the_permissions_back_to_admin_only_on_rollback()
    {
        $admin = Role::findOrCreate('admin', 'web');
        $superAdmin = Role::findOrCreate('super-admin', 'web');

        $this->migration()->down();

        $this->assertSame(self::PERMISSIONS, $admin->fresh()->permissions->pluck('name')->sort()->values()->all());
        $this->assertSame([], $superAdmin->fresh()->permissions->pluck('name')->all());
    }

    public function test_it_rolls_back_without_an_admin_role()
    {
        $this->migration()->down();

        $this->assertSame(
            self::PERMISSIONS,
            Permission::whereIn('name', self::PERMISSIONS)->pluck('name')->sort()->values()->all()
        );
    }

    public function test_the_home_page_opens_for_a_super_admin_without_the_infrastructure_menu()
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
