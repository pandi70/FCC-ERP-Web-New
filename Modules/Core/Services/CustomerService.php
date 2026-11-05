<?php

namespace Modules\Core\Services;

use App\Models\User;
use App\Support\NumberingService;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Customer;

class CustomerService
{
    public const SEQUENCE = 'customer_code';

    public const CODE_PADDING = 4;

    public function __construct(private NumberingService $numbers) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $contacts
     */
    public function create(array $data, array $contacts, User $by): Customer
    {
        return DB::transaction(function () use ($data, $contacts, $by) {
            $customer = new Customer($data);
            $customer->code = $this->nextCode();
            $customer->created_by = $by->id;
            $customer->updated_by = $by->id;
            $customer->save();

            $this->syncContacts($customer, $contacts);

            return $customer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $contacts
     */
    public function update(Customer $customer, array $data, array $contacts, User $by): Customer
    {
        return DB::transaction(function () use ($customer, $data, $contacts, $by) {
            $customer->fill($data);
            $customer->updated_by = $by->id;
            $customer->save();

            $this->syncContacts($customer, $contacts);

            return $customer;
        });
    }

    /**
     * Next customer code (0001, 0002 ...). The sequence is started after the
     * highest numeric code already in the table, so imported codes are never reused.
     */
    public function nextCode(): string
    {
        $this->numbers->ensure(self::SEQUENCE, 0, $this->highestNumericCode() + 1, self::CODE_PADDING);

        do {
            $code = $this->numbers->next(self::SEQUENCE);
        } while (Customer::query()->where('code', $code)->exists());

        return $code;
    }

    public function highestNumericCode(): int
    {
        return (int) Customer::query()
            ->pluck('code')
            ->filter(fn ($code) => ctype_digit((string) $code))
            ->map(fn ($code) => (int) $code)
            ->max();
    }

    /**
     * Replace the customer's contacts with the given rows. Rows with an id are
     * updated, rows without one are added, and contacts not in the list are removed.
     *
     * @param  array<int, array<string, mixed>>  $contacts
     */
    private function syncContacts(Customer $customer, array $contacts): void
    {
        $keep = [];

        foreach ($contacts as $row) {
            $values = [
                'name' => $row['name'],
                'designation' => $row['designation'] ?? null,
                'email' => $row['email'] ?? null,
                'phone' => $row['phone'] ?? null,
            ];

            $contact = ! empty($row['id'])
                ? $customer->contacts()->whereKey($row['id'])->first()
                : null;

            if ($contact !== null) {
                $contact->update($values);
            } else {
                $contact = $customer->contacts()->create($values);
            }

            $keep[] = $contact->id;
        }

        $customer->contacts()->whereNotIn('id', $keep)->delete();
    }
}
