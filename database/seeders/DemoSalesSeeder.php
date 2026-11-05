<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Core\Models\Customer;
use Modules\Core\Models\LookupValue;
use Modules\Sales\Services\ContractReviewService;
use Modules\Sales\Services\QuoteCustomerService;
use Modules\Sales\Services\QuoteService;
use Modules\Sales\Services\WorkOrderService;
use RuntimeException;

/**
 * DEMO DATA for trying the App Engg & Contracts screens on a development PC.
 * Never run on the live system: real masters come from the import commands.
 * Remove with `php artisan migrate:fresh --seed`.
 *
 *   php artisan db:seed --class=DemoSalesSeeder
 */
class DemoSalesSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be loaded in production.');
        }

        $this->call(PermissionSeeder::class);
        $this->lookups();
        $by = User::query()->where('username', 'admin')->first() ?? User::query()->firstOrFail();
        [$alpha, $beta] = $this->customers();

        $qcs = app(QuoteCustomerService::class);
        $qcAlpha = $qcs->create(['name' => 'DEMO Alpha Refineries', 'location' => 'Chennai', 'category_id' => 1, 'customer_type_id' => 1,
            'trade_type_id' => 1, 'industry_id' => 1, 'is_active' => true], [['name' => 'R. Kumar', 'designation' => 'Purchase Manager', 'mobile' => '98400 00000', 'email' => 'kumar@alpha.example']], $by);
        $qcAlpha->forceFill(['customer_id' => $alpha->id])->save();
        $qcEpc = $qcs->create(['name' => 'DEMO Gamma Engineering', 'location' => 'Mumbai', 'category_id' => 2, 'customer_type_id' => 2,
            'trade_type_id' => 1, 'is_active' => true], [['name' => 'S. Iyer', 'designation' => 'Lead Engineer']], $by);
        $qcs->create(['name' => 'DEMO Delta Fertilisers', 'location' => 'Vizag', 'category_id' => 1, 'customer_type_id' => 1,
            'trade_type_id' => 1, 'industry_id' => 3, 'is_active' => true], [['name' => 'P. Rao']], $by);

        $quotes = app(QuoteService::class);
        $base = ['proposal_type_id' => 2, 'trade_type_id' => 1, 'enquiry_type_id' => 1, 'mode_of_enquiry_id' => 1, 'industry_id' => 1,
            'application_engineer_id' => $by->id, 'currency_id' => 1, 'exchange_factor' => 1, 'enquiry_status_id' => 2,
            'emd_applicable_id' => 2, 'new_design_id' => 2, 'npd_requirement_id' => 2, 'ga_drawing_id' => 1, 'order_expected_id' => 1];

        // 1. A draft quote (no number yet)
        $quotes->save(null, ['customer_id' => $qcEpc->id, 'project' => 'DEMO Hydrogen unit', 'enquiry_receipt_date' => now()->toDateString(),
            'due_date' => now()->addDays(2)->toDateString()], [], [], $by, 1, true);

        // 2. A saved quote, overdue
        $quotes->save(null, $base + ['customer_id' => $qcEpc->id, 'epc_na' => true, 'end_user_tba' => true, 'project' => 'DEMO Boiler feed pumps',
            'customer_enquiry_ref' => 'RFQ-2201', 'enquiry_receipt_date' => now()->subDays(9)->toDateString(), 'due_date' => now()->subDays(7)->toDateString(),
            'valve_line_items' => 3, 'valve_qty' => 8, 'total_value' => 1250000, 'winning_probability' => 50], [], [], $by, 1, false);

        // 3. Won quote -> OA -> approved contract review
        $quote = $quotes->save(null, $base + ['customer_id' => $qcAlpha->id, 'epc_id' => $qcEpc->id, 'end_user_id' => $qcAlpha->id,
            'project' => 'DEMO Crude unit revamp', 'customer_enquiry_ref' => 'RFQ-2188', 'enquiry_receipt_date' => now()->subDays(40)->toDateString(),
            'due_date' => now()->subDays(38)->toDateString(), 'submission_date' => now()->subDays(38)->toDateString(),
            'valve_line_items' => 1, 'spare_line_items' => 1, 'valve_qty' => 3, 'spare_qty' => 2, 'total_value' => 780000,
            'winning_probability' => 80, 'certifications' => ['ped' => true, 'atex' => true]],
            [['payment_term_id' => 1, 'percent' => 30], ['payment_term_id' => 2, 'percent' => 70]], [['series_id' => 1, 'quantity' => 3]], $by, 1, false);

        $orders = app(WorkOrderService::class);
        $woData = fn (array $o) => array_merge([
            'wo_type_id' => 1, 'wo_date' => now()->subDays(20)->toDateString(), 'issue_date' => now()->subDays(20)->toDateString(),
            'customer_id' => $alpha->id, 'end_user_id' => $alpha->id, 'project' => 'DEMO Crude unit revamp', 'region_id' => 1, 'item_desc_id' => 1,
            'loi_no' => 'DEMO-LOI-77', 'loi_date' => now()->subDays(24)->toDateString(), 'customer_po_no' => 'DEMO-PO-4500987',
            'customer_po_date' => now()->subDays(22)->toDateString(), 'po_receipt_date' => now()->subDays(21)->toDateString(),
            'customer_delivery_date' => now()->addWeeks(20)->toDateString(), 'currency_id' => 1, 'exchange_factor' => 1,
            'valve_qty' => 3, 'spare_qty' => 2, 'total_value' => 780000, 'industry_id' => 1, 'app_engineer_id' => $by->id,
            'transaction_category_id' => 1, 'kind_attention' => 'Mr. R. Kumar, Purchase Manager',
        ], $o);
        $wo = $orders->create($woData([]), $by, 1, $quote);

        $crs = app(ContractReviewService::class);
        $cr = $crs->start($wo, $by);
        $crs->generateSerials($cr, [
            ['item_no' => 1, 'kind' => 'valve', 'quantity' => 3, 'tag_no' => 'FV-1101', 'description' => 'Globe control valve, pneumatic actuator',
                'valve_size' => '4"', 'rating' => '#300', 'model' => '1200', 'body_material' => 'A216 WCB', 'trim_material' => 'SS316+ST6',
                'uom' => 'NOS', 'unit_price' => '220000', 'discount_pct' => '0', 'requested_delivery_date' => now()->addWeeks(20)->toDateString()],
            ['item_no' => 2, 'kind' => 'spare', 'quantity' => 2, 'part_no' => 'SP-1200-TRIM', 'description' => 'Trim set for 1200 series 4"',
                'uom' => 'SET', 'unit_price' => '60000', 'discount_pct' => '0'],
        ], $by);
        $lines = $wo->lines()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['cdd' => now()->addWeeks(22)->toDateString(),
            'exworks_date' => now()->addWeeks(20)->toDateString(), 'unit_price' => null]])->all();
        foreach ($wo->lines as $line) {
            $lines[$line->id]['unit_price'] = (string) $line->unit_price;
            $lines[$line->id]['discount_pct'] = '0';
        }
        $cr = $crs->saveDraft($cr->fresh(), [
            'gad_template' => 'customer', 'gad_views_id' => 1, 'legal_flags' => ['ped' => true, 'atex' => true], 'legalisation_id' => 1,
            'ld_supply_limit' => 5, 'ld_supply_undelivered' => 0.5, 'payment_terms_id' => 1, 'payment_risk_id' => 1, 'warranty_id' => 1,
            'advance_bg_id' => 1, 'advance_bg_expiry' => now()->addMonths(8)->toDateString(),
            'price_basis_id' => 1, 'price_basis_location' => 'Chennai', 'delivery_terms_id' => 2, 'delivery_terms_location' => 'Chennai port',
            'packing_preservation_id' => 1, 'partial_shipment_id' => 2, 'no_of_shipments' => 1, 'cert_of_origin_id' => 1,
            'bill_to_id' => $alpha->id, 'bill_to_attention' => 'Accounts', 'sold_to_id' => $alpha->id,
        ], [
            'designStds' => [['valve_style_id' => 1, 'design_std_id' => 1]],
            'requirements' => [['type' => 'deviation', 'category_id' => 1, 'description' => 'Body WCB offered instead of WCC; accepted by customer.'],
                ['type' => 'non_standard', 'category_id' => 2, 'description' => 'Helium leak test on all valves.']],
            'legalItems' => [['clause' => '7.1', 'requirement' => 'PED category III certificate', 'document_ref' => 'PED-CERT'],
                ['clause' => '7.4', 'requirement' => 'ATEX conformity for actuator', 'document_ref' => 'ATEX-DOC']],
            'milestones' => [['milestone_id' => 1, 'percent' => 30, 'expected_collection_date' => now()->addWeeks(2)->toDateString()],
                ['milestone_id' => 2, 'percent' => 70, 'expected_collection_date' => now()->addWeeks(24)->toDateString()]],
            'shipTo' => [['code' => 'A', 'customer_id' => $alpha->id, 'attention' => 'Site stores']],
            'documents' => [['doc_desc_id' => 1, 'originator_id' => 1, 'doc_ref_no' => 'ALPHA-SPEC-0045', 'issue_no' => 2, 'issue_date' => now()->subDays(25)->toDateString(), 'active' => true]],
        ], $lines, [], $by);
        $cr = $crs->complete($cr, 'First issue after kick-off meeting', $by);
        $crs->approve($cr, $by);

        // 4. Work order with the contract review in draft (serial numbers generated)
        $wo2 = $orders->create($woData(['customer_id' => $beta->id, 'end_user_id' => null, 'project' => 'DEMO Boiler feed',
            'loi_no' => 'DEMO-LOI-91', 'customer_po_no' => 'DEMO-PO-7781', 'valve_qty' => 4, 'spare_qty' => 0, 'total_value' => 570000,
            'wo_date' => now()->subDays(6)->toDateString()]), $by, 1);
        $cr2 = $crs->start($wo2, $by);
        $crs->generateSerials($cr2, [['item_no' => 1, 'kind' => 'valve', 'quantity' => 4, 'tag_no' => 'PCV-21', 'description' => 'Pressure control valve 2" #600',
            'uom' => 'NOS', 'unit_price' => '142500', 'discount_pct' => '0']], $by);

        // 5. A fresh order waiting for its contract review
        $orders->create($woData(['customer_id' => $beta->id, 'end_user_id' => null, 'project' => 'DEMO Cooling water',
            'loi_no' => 'DEMO-LOI-95', 'customer_po_no' => 'DEMO-PO-7790', 'valve_qty' => 2, 'spare_qty' => 1, 'total_value' => 310000,
            'wo_date' => now()->subDays(4)->toDateString()]), $by, 1);
    }

    private function lookups(): void
    {
        $values = [
            'currency' => [[1, 'Indian Rupee', ['code' => 'INR']], [2, 'US Dollar', ['code' => 'USD']], [3, 'Euro', ['code' => 'EUR']]],
            'industry' => [[1, 'Oil & Gas - Refinery'], [2, 'Power'], [3, 'Fertiliser']],
            'country' => [[1, 'India'], [2, 'United Arab Emirates']],
            'sales_region' => [[1, 'South'], [2, 'West'], [3, 'Export - Middle East']],
            'market_segment' => [[1, 'Downstream'], [2, 'Utilities']],
            'payment_terms' => [[1, '30% advance, 70% against despatch documents'], [2, '100% within 45 days of delivery']],
            'price_basis' => [[1, 'Ex-works'], [2, 'FOB'], [3, 'CIF']],
            'misc_expense' => [[1, 'Included'], [2, 'Extra at actuals']],
            'payment_risk' => [[1, 'Low'], [2, 'Medium'], [3, 'High']],
            'milestone_payment' => [[1, 'Advance with PO'], [2, 'Against despatch']],
            'quote_customer_category' => [[1, 'End user'], [2, 'EPC / consultant']],
            'quote_customer_type' => [[1, 'Refinery / petrochem', ['code' => 'L1', 'category' => '1']], [2, 'EPC contractor', ['code' => 'E1', 'category' => '2']]],
            'quote_trade_type' => [[1, 'Domestic'], [2, 'Export']],
            'quote_geo_location' => [[1, 'South India'], [2, 'West India'], [3, 'Middle East']],
            'quote_type' => [[1, 'Budgetary'], [2, 'Firm']],
            'quote_mode_of_enquiry' => [[1, 'E-mail'], [2, 'Tender portal']],
            'quote_order_type' => [[1, 'Project'], [2, 'MRO / spares']],
            'quote_yes_no' => [[1, 'Yes'], [2, 'No']],
            'quote_yes_no_tba' => [[1, 'Yes'], [2, 'No'], [3, 'TBA']],
            'quote_submission_type' => [[1, 'E-mail'], [2, 'Portal upload']],
            'quote_status' => [[1, 'Under preparation'], [2, 'Submitted'], [3, 'Order received'], [4, 'Lost']],
            'quote_lost_reason' => [[1, 'Price'], [2, 'Delivery'], [3, 'Technical']],
            'quote_payment_terms' => [[1, 'Advance', ['code' => 'ADV']], [2, 'Against delivery', ['code' => 'DEL']]],
            'quote_series' => [[1, '1200 series', ['code' => '12']], [2, '5200 series', ['code' => '52']]],
            'wo_type' => [[1, 'Valve - domestic', ['code' => 'VD', 'service' => 'N']], [2, 'Valve - export', ['code' => 'VE', 'service' => 'N']],
                [3, 'Service - domestic', ['code' => 'SD', 'service' => 'Y']]],
            'oa_item_desc' => [[1, 'Control valves'], [2, 'Spares']],
            'croe_trans_category' => [[1, 'Third party sale']],
            'cr_applicable' => [[1, 'Applicable'], [2, 'Not applicable']],
            'cr_app_specify' => [[1, 'Applicable - 10% of order value'], [2, 'Not applicable']],
            'cr_warranty' => [[1, '12 months from commissioning or 18 months from despatch']],
            'cr_packing_preservation' => [[1, 'Seaworthy wooden box'], [2, 'Domestic packing']],
            'cr_valve_style' => [[1, 'Globe'], [2, 'Butterfly']],
            'croe_design_std' => [[1, 'ASME B16.34'], [2, 'API 6D']],
            'croe_dev_category' => [[1, 'Material'], [2, 'Testing'], [3, 'Documentation']],
            'croe_views' => [[1, '3 views with BOM'], [2, '2 views']],
            'croe_legalisation' => [[1, 'Not required'], [2, 'Chamber of commerce']],
            'croe_doc_desc' => [[1, 'Customer specification'], [2, 'Datasheet']],
            'croe_doc_originator' => [[1, 'Customer'], [2, 'EPC']],
        ];
        foreach ($values as $list => $rows) {
            foreach ($rows as $row) {
                LookupValue::query()->firstOrCreate(['list' => $list, 'legacy_id' => $row[0]], ['name' => $row[1], 'meta' => $row[2] ?? null, 'sort_order' => $row[0]]);
            }
        }
    }

    /** @return array<int, Customer> */
    private function customers(): array
    {
        return array_map(function ($row) {
            $customer = Customer::query()->where('code', $row[0])->first() ?? new Customer;
            $customer->fill(['company_name' => $row[1], 'address1' => $row[2], 'city' => $row[3], 'country' => 'India', 'gst' => $row[4], 'is_active' => true]);
            $customer->code = $row[0];
            $customer->save();

            return $customer;
        }, [
            ['9001', 'DEMO Alpha Refineries Ltd', 'Plot 12, SIPCOT Industrial Estate', 'Chennai', '33ABCDE1234F1Z5'],
            ['9002', 'DEMO Beta Power Corporation', '5th Floor, Nariman Point', 'Mumbai', '27ABCDE1234F1Z2'],
        ]);
    }
}
