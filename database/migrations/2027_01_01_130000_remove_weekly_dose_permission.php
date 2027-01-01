<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RemoveWeeklyDosePermission extends Migration
{
    private const PERMISSION = 'weeklydoses.view';

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Deleting through the model also clears the permission cache.
        Permission::where('name', self::PERMISSION)->get()->each->delete();
    }

    /**
     * Reverse the migrations.
     *
     * Admin and employee get the permission back, as the old seeder did.
     *
     * @return void
     */
    public function down()
    {
        $permission = Permission::findOrCreate(self::PERMISSION);

        Role::whereIn('name', ['admin', 'employee'])->get()->each->givePermissionTo($permission);
    }
}
