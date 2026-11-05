<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_only_shows_permitted_screens(): void
    {
        $user = $this->userWith('core.customers.view');

        $this->loginAs($user)->get(route('core.customers.index'))
            ->assertOk()
            ->assertSee('Customers')
            ->assertDontSee('Lookup Lists')
            ->assertDontSee('Users');
    }

    public function test_user_without_permission_gets_403(): void
    {
        $user = $this->userWith();

        $this->loginAs($user)->get(route('core.customers.index'))->assertForbidden();
        $this->loginAs($user)->get(route('core.users.index'))->assertForbidden();
        $this->loginAs($user)->get(route('sales.index'))->assertForbidden();
    }

    public function test_administrator_role_can_open_everything(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(config('fcc.admin_role'));

        foreach (['core.customers.index', 'core.customers.create', 'core.lookups.index', 'core.users.index', 'core.roles.index', 'sales.index'] as $route) {
            $this->loginAs($admin)->get(route($route))->assertOk();
        }
    }

    public function test_every_module_permission_is_seeded(): void
    {
        $this->seed(PermissionSeeder::class);

        foreach (config('fcc_permissions') as $permissions) {
            foreach (array_keys($permissions) as $name) {
                $this->assertDatabaseHas('permissions', ['name' => $name]);
            }
        }
    }
}
