<?php

namespace Modules\Sales\Services;

use App\Support\NumberingService;
use Illuminate\Validation\ValidationException;
use Modules\Core\Services\LookupService;

/**
 * Document numbers as defined in CR Rev 4.4. One counter for all units, so a
 * number can never be given twice across plants.
 */
class SalesNumbers
{
    public function __construct(private NumberingService $numbers, private LookupService $lookups) {}

    /** Q + YY + 5-digit running number, e.g. Q2600001 (2.2). */
    public function quote(): string
    {
        $year = now()->format('y');
        $config = config('fcc_sales.numbering.quote');
        $prefix = str_replace('{yy}', $year, $config['prefix']);
        $key = "quote.{$year}";
        $this->numbers->ensure($key, 0, 1, $config['padding'], $prefix);

        return $this->numbers->next($key);
    }

    /** YY + 4-digit running number + WO type code, e.g. 260001VD (2.3). */
    public function workOrder(int $woTypeId): string
    {
        $code = strtoupper(trim((string) ($this->lookups->metaField('wo_type', 'code')[$woTypeId] ?? '')));
        if ($code === '' || strlen($code) > 4 || ! ctype_alnum($code)) {
            throw ValidationException::withMessages(['wo_type_id' => 'This work order type has no valid code. Set its code on Lookup Lists > Work order type.']);
        }

        $year = now()->format('y');
        $key = "work_order.{$year}";
        $this->numbers->ensure($key, 0, 1, config('fcc_sales.numbering.work_order.padding'));

        return $year.$this->numbers->next($key).$code;
    }

    /** <customer type code>-<4 digits>, e.g. L1-0001 (2.1.1). Counter per type code. */
    public function quoteCustomer(int $customerTypeId): string
    {
        $code = strtoupper(trim((string) ($this->lookups->metaField('quote_customer_type', 'code')[$customerTypeId] ?? '')));
        if ($code === '' || strlen($code) > 4 || ! ctype_alnum($code)) {
            throw ValidationException::withMessages(['customer_type_id' => 'This customer type has no valid code. Set its code on Lookup Lists > Quote customer type.']);
        }

        $key = "quote_customer.{$code}";
        $this->numbers->ensure($key, 0, 1, config('fcc_sales.numbering.quote_customer.padding'), $code.'-');

        return $this->numbers->next($key);
    }
}
