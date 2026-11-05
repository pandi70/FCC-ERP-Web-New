<?php

namespace Modules\Sales\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Customer;
use Modules\Core\Services\CustomerService;
use Modules\Sales\Models\QuoteCustomer;

/** Quote customers (CR Rev 4.4, 2.1.1). */
class QuoteCustomerService
{
    public function __construct(private SalesNumbers $numbers, private CustomerService $customers) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $contacts
     */
    public function create(array $data, array $contacts, User $by): QuoteCustomer
    {
        $this->assertContacts($contacts);

        return DB::transaction(function () use ($data, $contacts, $by) {
            $qc = new QuoteCustomer($data);
            $qc->code = $this->numbers->quoteCustomer((int) $data['customer_type_id']);
            $qc->created_by = $by->id;
            $qc->updated_by = $by->id;
            $qc->save();
            $this->replaceContacts($qc, $contacts);

            return $qc;
        });
    }

    /**
     * Category and code cannot change after creation (2.1.1 edit mode).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $contacts
     */
    public function update(QuoteCustomer $qc, array $data, array $contacts, User $by): QuoteCustomer
    {
        $this->assertContacts($contacts);
        unset($data['category_id']);

        return DB::transaction(function () use ($qc, $data, $contacts, $by) {
            $qc->fill($data);
            $qc->updated_by = $by->id;
            $qc->save();
            // As in the desktop ERP: existing contact rows are replaced by the rows on screen.
            $this->replaceContacts($qc, $contacts);

            return $qc;
        });
    }

    /**
     * When the quote becomes an order the quote customer can be registered in the
     * customer master (2.1.1 overview). Address details are completed there later.
     */
    public function registerAsCustomer(QuoteCustomer $qc, User $by): Customer
    {
        if ($qc->customer_id !== null) {
            return $qc->customer;
        }

        return DB::transaction(function () use ($qc, $by) {
            $existing = Customer::query()->where('company_name', $qc->name)->where('city', $qc->location)->first();
            $customer = $existing ?? $this->customers->create(['company_name' => $qc->name, 'city' => $qc->location, 'is_active' => true], [], $by);
            if ($existing === null) {
                foreach ($qc->contacts as $contact) {
                    $customer->contacts()->create([
                        'name' => $contact->name, 'designation' => $contact->designation,
                        'email' => $contact->email, 'phone' => $contact->mobile,
                    ]);
                }
            }
            $qc->forceFill(['customer_id' => $customer->id])->save();

            return $customer;
        });
    }

    /** @param  array<int, array<string, mixed>>  $contacts */
    private function assertContacts(array $contacts): void
    {
        if ($contacts === []) {
            throw ValidationException::withMessages(['contacts' => 'Add at least one contact person.']);
        }
    }

    /** @param  array<int, array<string, mixed>>  $contacts */
    private function replaceContacts(QuoteCustomer $qc, array $contacts): void
    {
        $qc->contacts()->delete();
        foreach ($contacts as $row) {
            unset($row['id']);
            $qc->contacts()->create($row);
        }
    }
}
