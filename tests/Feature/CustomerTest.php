<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Livewire\CustomerForm;
use Modules\Core\Livewire\CustomerList;
use Modules\Core\Models\Customer;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private function creator()
    {
        return $this->userWith('core.customers.view', 'core.customers.create', 'core.customers.update');
    }

    public function test_new_customers_get_sequential_four_digit_codes(): void
    {
        $this->loginAs($this->creator());

        Livewire::test(CustomerForm::class)
            ->set('form.company_name', 'Alpha Refineries Ltd')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('core.customers.index'));

        Livewire::test(CustomerForm::class)
            ->set('form.company_name', 'Beta Chemicals')
            ->call('save');

        $this->assertSame(['0001', '0002'], Customer::orderBy('code')->pluck('code')->all());
    }

    public function test_codes_continue_after_imported_customers(): void
    {
        $this->loginAs($this->creator());
        $imported = new Customer(['company_name' => 'Imported Co']);
        $imported->code = '0457';
        $imported->save();

        Livewire::test(CustomerForm::class)->set('form.company_name', 'New Co')->call('save');

        $this->assertDatabaseHas('customers', ['company_name' => 'New Co', 'code' => '0458']);
    }

    public function test_gst_and_pan_are_validated_and_upper_cased(): void
    {
        $this->loginAs($this->creator());

        Livewire::test(CustomerForm::class)
            ->set('form.company_name', 'Gamma')
            ->set('form.gst', '33ABCDE1234')
            ->call('save')
            ->assertHasErrors(['form.gst']);

        Livewire::test(CustomerForm::class)
            ->set('form.company_name', 'Gamma')
            ->set('form.gst', '33abcde1234f1z5')
            ->set('form.pan', 'abcde1234f')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', ['company_name' => 'Gamma', 'gst' => '33ABCDE1234F1Z5', 'pan' => 'ABCDE1234F']);
    }

    public function test_contacts_are_added_updated_and_removed(): void
    {
        $this->loginAs($this->creator());

        Livewire::test(CustomerForm::class)
            ->set('form.company_name', 'Delta')
            ->call('addContact')->set('contacts.0.name', 'Anand')
            ->call('addContact')->set('contacts.1.name', 'Bala')
            ->call('save')
            ->assertHasNoErrors();

        $customer = Customer::where('company_name', 'Delta')->firstOrFail();
        $this->assertSame(['Anand', 'Bala'], $customer->contacts()->orderBy('id')->pluck('name')->all());

        Livewire::test(CustomerForm::class, ['customer' => $customer])
            ->set('contacts.0.designation', 'Purchase Manager')
            ->call('removeContact', 1)
            ->call('save')
            ->assertHasNoErrors();

        $contacts = $customer->contacts()->get();
        $this->assertCount(1, $contacts);
        $this->assertSame('Purchase Manager', $contacts->first()->designation);
    }

    public function test_view_only_user_cannot_save(): void
    {
        $customer = new Customer(['company_name' => 'Epsilon']);
        $customer->code = '0001';
        $customer->save();

        $this->loginAs($this->userWith('core.customers.view'));

        Livewire::test(CustomerForm::class, ['customer' => $customer])
            ->assertSet('readOnly', true)
            ->set('form.company_name', 'Changed')
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseHas('customers', ['code' => '0001', 'company_name' => 'Epsilon']);
    }

    public function test_list_search_filters_by_name_and_status(): void
    {
        $this->loginAs($this->userWith('core.customers.view'));
        foreach ([['0001', 'Alpha Valves', true], ['0002', 'Beta Pumps', true], ['0003', 'Alpha Old', false]] as [$code, $name, $active]) {
            $c = new Customer(['company_name' => $name, 'is_active' => $active]);
            $c->code = $code;
            $c->save();
        }

        Livewire::test(CustomerList::class)
            ->set('search', 'Alpha')
            ->assertSee('Alpha Valves')
            ->assertDontSee('Beta Pumps')
            ->assertDontSee('Alpha Old')
            ->set('status', 'all')
            ->assertSee('Alpha Old');
    }

    public function test_changes_are_recorded_in_the_activity_log(): void
    {
        $this->loginAs($this->creator());

        Livewire::test(CustomerForm::class)->set('form.company_name', 'Zeta')->call('save');

        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'created']);
    }
}
