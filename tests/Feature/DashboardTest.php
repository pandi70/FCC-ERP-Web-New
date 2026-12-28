<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Home page: the desktop ERP launcher, and the module menu once a module is opened. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_sees_only_modules_built_in_the_web_erp(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create(['name' => 'Periyapandi P']);
        $admin->assignRole(config('fcc.admin_role'));

        $this->loginAs($admin)->get(route('home'))
            ->assertOk()
            ->assertSee('Periyapandi P')
            ->assertSee('Periyapandi')
            ->assertSeeInOrder(['Order Management', 'Sales', 'Contract Review', 'Planning &amp; Scheduling', 'Design', 'Purchasing', 'Administration'], false)
            ->assertSee('href="'.route('sales.index').'"', false)
            ->assertSee('href="'.route('bom.part-codes').'"', false)
            ->assertSee('href="'.route('planning.schedules.index').'"', false)
            ->assertSee('open work orders')
            ->assertSee('Purchasing')->assertSee('POs awaiting approval')
            ->assertDontSee('Kitting')
            ->assertSee('Valve Test Certification')->assertSee('AANs awaiting Quality')->assertSee('released serials without a lot')
            ->assertSee('id="hp-find"', false)
            ->assertDontSee('Packing Slip')
            ->assertDontSee('Engineering review')
            ->assertDontSee('Standard Tables');
    }

    public function test_cards_follow_permissions(): void
    {
        $this->loginAs($this->userWith('bom.masters.view'))->get(route('home'))
            ->assertOk()
            ->assertSee('Design')
            ->assertSee('href="'.route('bom.trees').'"', false)
            ->assertDontSee('Contract Review')
            ->assertDontSee('Import old BOM data')
            ->assertDontSee('Order Entry');
    }

    public function test_opening_a_module_shows_only_its_menu(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(config('fcc.admin_role'));

        $this->loginAs($admin)->get(route('bom.part-codes'))
            ->assertOk()
            ->assertSee('Home (all modules)')
            ->assertSee('Material Codes')
            ->assertDontSee('Quote Register')
            ->assertDontSee('Manufacturing Schedule');

        // Customers is a Core screen listed in the Sales menu: Sales stays open
        $this->get(route('core.customers.index'))->assertSee('Quote Register')->assertDontSee('Material Codes');
    }

    public function test_user_without_role_is_told_to_ask_for_access(): void
    {
        $this->loginAs($this->userWith())->get(route('home'))
            ->assertOk()
            ->assertSee('You do not have access to any screens yet');
    }
}
