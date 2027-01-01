<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RemoveInfrastructurePermissions extends Migration
{
    private const PERMISSIONS = [
        'infrastructure.billings.create',
        'infrastructure.billings.view',
        'infrastructure.billings.update',
        'infrastructure.billings.delete',
        'infrastructure.backups.create',
        'infrastructure.backups.view',
        'infrastructure.backups.update',
        'infrastructure.backups.delete',
        'infrastructure.ec2-instances.create',
        'infrastructure.ec2-instances.view',
        'infrastructure.ec2-instances.update',
        'infrastructure.ec2-instances.delete',
    ];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Deleting through the model also clears the permission cache.
        Permission::whereIn('name', self::PERMISSIONS)->get()->each->delete();
    }

    /**
     * Reverse the migrations.
     *
     * Only the admin role gets the permissions back, as the old seeder did.
     *
     * @return void
     */
    public function down()
    {
        $adminRole = Role::where('name', 'admin')->first();

        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::findOrCreate($name);

            if ($adminRole) {
                $adminRole->givePermissionTo($permission);
            }
        }
    }
}
