<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The whole demo database, start to end, for trying every screen. Only for the separate fcc_erp_demo database:
 *
 *   set DB_DATABASE=fcc_erp_demo
 *   php artisan migrate:fresh --seed --seeder=DemoAllSeeder --force
 *
 * Login: admin / password (unit 1).
 */
class DemoAllSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || DB::getDatabaseName() !== 'fcc_erp_demo') {
            throw new RuntimeException('Demo data is only loaded into the fcc_erp_demo database.');
        }
        $this->call(PermissionSeeder::class);
        $admin = User::query()->firstOrNew(['username' => 'admin']);
        $admin->fill(['name' => 'Demo Administrator', 'empcode' => 'E0001', 'is_active' => true]);
        $admin->password = 'password';
        $admin->save();
        $admin->assignRole(config('fcc.admin_role'));

        $this->call([DemoSalesSeeder::class, DemoBomSeeder::class, DemoFlowSeeder::class]);
    }
}
