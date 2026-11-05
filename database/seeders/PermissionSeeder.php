<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission listed in the modules' config/permissions.php and
 * the Administrator role. Run after adding permissions to a module.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('fcc_permissions', []) as $permissions) {
            foreach (array_keys($permissions) as $name) {
                Permission::findOrCreate($name, 'web');
            }
        }

        // Administrator is allowed everything through Gate::before (AppServiceProvider).
        Role::findOrCreate(config('fcc.admin_role'), 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
