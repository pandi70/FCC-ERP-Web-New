<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Livewire\LookupManager;
use Modules\Core\Models\LookupValue;
use Modules\Core\Services\LookupService;
use Tests\TestCase;

class LookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_value_continues_after_the_highest_legacy_id(): void
    {
        $this->loginAs($this->userWith('core.lookups.manage'));
        LookupValue::create(['list' => 'croe_design_std', 'legacy_id' => 14, 'name' => 'ASME B16.34']);

        Livewire::test(LookupManager::class)
            ->set('list', 'croe_design_std')
            ->call('create')
            ->assertSet('row.legacy_id', 15)
            ->set('row.name', 'API 6D')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('lookup_values', ['list' => 'croe_design_std', 'legacy_id' => 15, 'name' => 'API 6D']);
    }

    public function test_editing_never_changes_the_id(): void
    {
        $this->loginAs($this->userWith('core.lookups.manage'));
        $value = LookupValue::create(['list' => 'country', 'legacy_id' => 7, 'name' => 'Indai']);

        Livewire::test(LookupManager::class)
            ->set('list', 'country')
            ->call('edit', $value->id)
            ->set('row.name', 'India')
            ->set('row.legacy_id', 99)
            ->call('save');

        $this->assertDatabaseHas('lookup_values', ['id' => $value->id, 'legacy_id' => 7, 'name' => 'India']);
    }

    public function test_extra_fields_are_kept_in_meta(): void
    {
        $this->loginAs($this->userWith('core.lookups.manage'));

        Livewire::test(LookupManager::class)
            ->set('list', 'currency')
            ->call('create')
            ->set('row.name', 'US Dollar')
            ->set('row.meta.code', 'USD')
            ->set('row.meta.sales_rate', '84.25')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['code' => 'USD', 'sales_rate' => '84.25'], LookupValue::where('list', 'currency')->first()->meta);
    }

    public function test_dropdown_options_refresh_after_a_change(): void
    {
        $service = app(LookupService::class);
        $value = LookupValue::create(['list' => 'cr_applicable', 'legacy_id' => 1, 'name' => 'Applicable']);
        LookupValue::create(['list' => 'cr_applicable', 'legacy_id' => 2, 'name' => 'Not applicable']);

        $this->assertSame([1 => 'Applicable', 2 => 'Not applicable'], $service->options('cr_applicable'));

        $value->update(['is_active' => false]);

        $this->assertSame([2 => 'Not applicable'], $service->options('cr_applicable'));
        $this->assertSame('Applicable', $service->name('cr_applicable', 1), 'inactive values still show on old records');
    }

    public function test_unknown_list_cannot_be_opened(): void
    {
        $this->loginAs($this->userWith('core.lookups.manage'));

        Livewire::test(LookupManager::class)
            ->set('list', 'users')
            ->assertStatus(404);
    }
}
