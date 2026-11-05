<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Safe to run again.
     * Creates no users: use `php artisan fcc:create-admin` for the first login.
     */
    public function run(): void
    {
        $this->call(PermissionSeeder::class);
    }
}
