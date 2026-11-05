<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Customer;
use Modules\Core\Models\LookupValue;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\QuoteCustomer;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewService;
use Modules\Sales\Services\QuoteCustomerService;
use Modules\Sales\Services\WorkOrderService;
use Tests\TestCase;

abstract class SalesTestCase extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $lists = [
            'currency' => [[1, 'Indian Rupee', ['code' => 'INR']], [2, 'US Dollar', ['code' => 'USD']]],
            'quote_customer_category' => [[1, 'End user'], [2, 'EPC']],
            'quote_customer_type' => [[1, 'Refinery', ['code' => 'L1', 'category' => '1']], [2, 'EPC contractor', ['code' => 'E1', 'category' => '2']]],
            'quote_trade_type' => [[1, 'Domestic'], [2, 'Export']],
            'quote_type' => [[1, 'Budgetary'], [2, 'Firm']],
            'quote_order_type' => [[1, 'Project'], [2, 'MRO']],
            'quote_mode_of_enquiry' => [[1, 'E-mail']],
            'quote_status' => [[1, 'Under preparation'], [2, 'Submitted']],
            'quote_yes_no' => [[1, 'Yes'], [2, 'No']],
            'quote_payment_terms' => [[1, 'Advance', ['code' => 'ADV']], [2, 'Against delivery', ['code' => 'DEL']]],
            'quote_series' => [[1, '1200 series', ['code' => '12']]],
            'wo_type' => [[1, 'Valve domestic', ['code' => 'VD', 'service' => 'N']], [2, 'Service domestic', ['code' => 'SD', 'service' => 'Y']], [3, 'No code', []]],
            'payment_terms' => [[1, '30% advance, 70% on delivery']],
            'price_basis' => [[1, 'Ex-works Chennai'], [2, 'FOB Chennai']],
            'cr_packing_preservation' => [[1, 'Seaworthy']],
            'croe_views' => [[1, '3 views']],
            'milestone_payment' => [[1, 'Advance'], [2, 'On delivery']],
        ];
        foreach ($lists as $list => $rows) {
            foreach ($rows as $row) {
                LookupValue::create(['list' => $list, 'legacy_id' => $row[0], 'name' => $row[1], 'meta' => $row[2] ?? null]);
            }
        }

        $this->customer = new Customer(['company_name' => 'Alpha Refineries Ltd', 'city' => 'Chennai']);
        $this->customer->code = '0001';
        $this->customer->save();

        $this->user = $this->userWith(...array_merge(array_keys(config('fcc_permissions.sales')), ['core.customers.create', 'core.customers.view']));
        $this->loginAs($this->user);
    }

    protected function quoteCustomer(string $name = 'Alpha Refineries', string $location = 'Chennai'): QuoteCustomer
    {
        return app(QuoteCustomerService::class)->create(
            ['name' => $name, 'location' => $location, 'category_id' => 1, 'customer_type_id' => 1, 'is_active' => true],
            [['name' => 'Ravi', 'designation' => 'Purchase']], $this->user);
    }

    /** @param array<string, mixed> $overrides */
    protected function workOrder(array $overrides = []): WorkOrder
    {
        return app(WorkOrderService::class)->create(array_merge([
            'wo_type_id' => 1, 'wo_date' => now()->toDateString(), 'issue_date' => now()->toDateString(),
            'customer_id' => $this->customer->id, 'loi_no' => 'LOI-1', 'customer_po_no' => 'PO-1',
            'customer_po_date' => now()->subDay()->toDateString(), 'po_receipt_date' => now()->toDateString(),
            'currency_id' => 1, 'exchange_factor' => 1, 'valve_qty' => 2, 'spare_qty' => 1, 'total_value' => 300000,
            'app_engineer_id' => $this->user->id,
        ], $overrides), $this->user, 1);
    }

    /** Line items matching the default work order: 2 valves + 1 spare. @return array<int, array<string, mixed>> */
    protected function items(): array
    {
        return [
            ['item_no' => 1, 'kind' => 'valve', 'quantity' => 2, 'description' => 'Globe valve 4" #300', 'uom' => 'NOS', 'unit_price' => '100000', 'discount_pct' => '0'],
            ['item_no' => 2, 'kind' => 'spare', 'quantity' => 1, 'description' => 'Trim set', 'part_no' => 'SP-77', 'uom' => 'SET', 'unit_price' => '100000', 'discount_pct' => '0'],
        ];
    }

    /** A contract review with serials and every section filled, ready to complete. */
    protected function readyReview(WorkOrder $wo): ContractReview
    {
        $service = app(ContractReviewService::class);
        $cr = $service->start($wo, $this->user);
        $service->generateSerials($cr, $this->items(), $this->user);
        $lines = $wo->lines()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['cdd' => now()->addMonths(4)->toDateString()]])->all();

        return $service->saveDraft($cr->fresh(), [
            'gad_template' => 'fcc', 'gad_views_id' => 1, 'payment_terms_id' => 1, 'price_basis_id' => 1, 'delivery_terms_id' => 2,
            'packing_preservation_id' => 1, 'bill_to_id' => $this->customer->id, 'sold_to_id' => $this->customer->id, 'legal_flags' => ['ped' => true],
        ], ['legalItems' => [['clause' => '7.1', 'requirement' => 'PED category III certificate']],
            'shipTo' => [['code' => 'A', 'customer_id' => $this->customer->id]]], $lines, [], $this->user);
    }
}
