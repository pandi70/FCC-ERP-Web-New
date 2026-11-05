<?php

namespace Modules\Purchase\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;

/** Supplier master and supplier prices (desktop SupplierMaster.cs, suppriceandleadtime.cs). */
class SupplierService
{
    /**
     * Desktop createvendorcode(): first letter of the name + running number for that letter,
     * three digits (A001 ... A099, A100 ...).
     */
    public function nextCode(string $name): string
    {
        $letter = strtoupper(mb_substr(trim($name), 0, 1)) ?: 'X';
        $max = Supplier::query()->where('code', 'like', $letter.'%')->pluck('code')
            ->map(fn ($c) => substr($c, 1))->filter(fn ($n) => ctype_digit($n))->map(fn ($n) => (int) $n)->max();

        return $letter.str_pad((string) ((int) $max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{name: string, designation?: ?string, mobile?: ?string, email?: ?string}>  $contacts
     */
    public function save(?Supplier $supplier, array $data, array $contacts, User $by): Supplier
    {
        return Cache::lock('purchase:supplier-code', 15)->block(10, fn () => DB::transaction(function () use ($supplier, $data, $contacts, $by) {
            if ($supplier === null) {
                $supplier = new Supplier;
                $supplier->forceFill(['code' => $this->nextCode($data['name']), 'created_by_code' => $by->empcode ?: $by->username]);
            }
            $supplier->fill($data)->save();
            $supplier->contacts()->delete();
            foreach ($contacts as $contact) {
                $supplier->contacts()->create(array_intersect_key($contact, array_flip(['name', 'designation', 'mobile', 'email'])));
            }

            return $supplier->fresh('contacts');
        }));
    }

    /** One price per supplier and part number ("Already Partnumber Mapped With Selected Vendor"). @param array<string, mixed> $data */
    public function savePrice(?SupplierPrice $price, array $data, User $by): SupplierPrice
    {
        $price ??= new SupplierPrice;
        $price->fill($data + ['updated_by_code' => $by->empcode ?: $by->username])->save();

        return $price;
    }
}
