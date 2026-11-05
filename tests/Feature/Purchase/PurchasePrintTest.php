<?php

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Modules\Bom\Services\DocumentSchedule;
use Modules\Core\Models\LookupValue;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\PurchaseOrderService;
use Tests\TestCase;

/** PO print in the FR/PU/001 format: Annexure-1 with raw material and weight rate, Annexure-2 documents. */
class PurchasePrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        LookupValue::create(['list' => 'currency', 'legacy_id' => 1, 'name' => 'Indian Rupee', 'meta' => ['code' => 'INR']]);
        $now = now();
        DB::table('bom_part_codes')->insert([
            ['part_code' => '1023448', 'kind' => 'P', 'description' => 'Plug', 'ref_document' => '1023448', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now],
            ['part_code' => '1036001/03', 'kind' => 'P', 'description' => 'Round Bar Ø40 mm', 'ref_document' => null, 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('bom_material_codes')->insert(['mat_code' => 'M03006', 'description' => 'A479 S31600 / S31603', 'ref_docs' => 'PTS020', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('bom_part_numbers')->insert([
            ['part_number' => '1023448-M04113', 'part_code' => '1023448', 'mat_code' => 'M04113', 'description' => "Plug, 2in, 0.75inSB\r\n A479 S316/316L W/CoCr-A, SA", 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now],
            ['part_number' => '1036001/03-M03006', 'part_code' => '1036001/03', 'mat_code' => 'M03006', 'description' => "Round Bar Ø40 mm\r\n A479 S31600 / S31603", 'uom' => 'Each', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('bom_tree_items')->insert(['tree_no' => 'TREEA0001', 'parent_part_number' => '1023448-M04113', 'child_part_number' => '1036001/03-M03006', 'qty' => 1, 'created_at' => $now, 'updated_at' => $now]);
        // 1023448: issue 1 from 2024-01-01, revised to issue 2 on 2026-06-01. PTS020 issue 3, released 2025-01-01, with supplement W0102.
        DB::table('bom_documents')->insert([
            ['ref_document' => '1023448', 'issue_no' => 2, 'description' => 'Plug, 2in', 'status' => 2, 'available_on' => '2024-01-01', 'created_at' => $now, 'updated_at' => $now],
            ['ref_document' => 'PTS020', 'issue_no' => 3, 'description' => 'PTS, Bar', 'status' => 2, 'available_on' => '2025-01-01', 'created_at' => $now, 'updated_at' => $now],
            ['ref_document' => 'W0102', 'issue_no' => 1, 'description' => 'Heat treatment', 'status' => 2, 'available_on' => '2025-01-01', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('bom_document_revisions')->insert(['ref_document' => '1023448', 'issue_no' => 1, 'revised_on' => '2026-06-01']);
        DB::table('bom_document_supplements')->insert(['ref_document' => 'PTS020', 'supplement' => 'W0102']);

        $this->loginAs($this->userWith(...array_keys(config('fcc_permissions.purchase'))));
    }

    public function test_po_downloads_as_pdf_file(): void
    {
        $supplier = new Supplier(['name' => 'Power Tech', 'address' => 'Golden Avenue', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $supplier->forceFill(['code' => 'P007'])->save();
        $po = app(PurchaseOrderService::class)->place(['po_date' => '2026-11-03', 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $supplier->id, 'quote_ref' => 'Mail',
            'currency_id' => 1, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'ship_company' => 'FCC', 'ship_address1' => 'K22', 'ship_address2' => 'SIPCOT',
            'ship_city' => 'Chennai', 'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => '1023448-M04113', 'qty' => 1, 'unit_value' => 2147, 'due_date' => '2027-01-11']], [], auth()->user(), 1);
        config(['fcc.pdf_browser' => 'chrome']);

        // The browser writes the PDF named in --print-to-pdf; the page it reads has no Print/Download buttons
        Process::fake(function (PendingProcess $process) {
            $args = collect($process->command);
            $page = substr((string) $args->last(), strlen('file:///'));
            $html = file_get_contents(is_file($page) ? $page : '/'.$page);
            file_put_contents(substr($args->first(fn ($a) => str_starts_with($a, '--print-to-pdf=')), 15), str_contains($html, 'Download PDF') ? 'buttons' : '%PDF-1.4 test');

            return Process::result();
        });
        $response = $this->get(route('purchase.orders.pdf', $po))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('attachment; filename="PO-'.$po->po_no.'.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.4 test', $response->getContent());

        // No PDF made: back to the print page with the reason
        Process::fake(fn () => Process::result(errorOutput: 'browser crashed'));
        $this->get(route('purchase.orders.pdf', $po))->assertRedirect(route('purchase.orders.print', $po));
        $this->get(route('purchase.orders.print', $po))->assertSee('browser crashed')->assertSee('Download PDF');
    }

    public function test_document_issue_follows_the_po_date(): void
    {
        $docs = app(DocumentSchedule::class);
        $this->assertSame(['1023448'], $docs->documentsFor('1023448-M04113'));
        $this->assertSame(['PTS020', 'W0102'], $docs->documentsFor('1036001/03-M03006'));        // material document and its supplement
        $this->assertNull($docs->issueOn('1023448', Carbon::parse('2023-12-31'))['issue']);       // not released yet
        $this->assertSame(1, $docs->issueOn('1023448', Carbon::parse('2026-05-31'))['issue']);
        $this->assertSame(2, $docs->issueOn('1023448', Carbon::parse('2026-06-01'))['issue']);    // revised that day
    }

    public function test_direct_p_part_po_prints_raw_material_rate_and_documents(): void
    {
        $supplier = new Supplier(['name' => 'Power Tech', 'address' => 'Golden Avenue', 'city' => 'Chennai', 'cgst' => 9, 'sgst' => 9]);
        $supplier->forceFill(['code' => 'P007'])->save();
        DB::table('pur_supplier_prices')->insert(['supplier_id' => $supplier->id, 'part_number' => '1023448-M04113', 'unit_price' => 2147, 'rate_per_kg' => 528, 'weight' => 0.9,
            'currency_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $po = app(PurchaseOrderService::class)->place(['po_date' => '2026-11-03', 'po_type' => 0, 'po_for' => 'components', 'supplier_id' => $supplier->id, 'quote_ref' => 'Mail',
            'currency_id' => 1, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'tcs' => 0, 'direct_p_part' => true, 'ship_company' => 'FCC', 'ship_address1' => 'K22', 'ship_address2' => 'SIPCOT',
            'ship_city' => 'Chennai', 'ship_state' => 'TN', 'ship_pincode' => '602117', 'ship_country' => 'India'],
            [['part_number' => '1023448-M04113', 'qty' => 1, 'unit_value' => 2147, 'due_date' => '2027-01-11']], [], auth()->user(), 1);

        $line = $po->lines->first();
        $this->assertSame(['1036001/03-M03006'], $line->rm_part_numbers);
        $this->assertSame('528.00', (string) $line->rate_per_kg);

        $this->get(route('purchase.orders.print', $po))->assertOk()
            ->assertSee('Annexure -1 : PO Items Schedule')->assertSee('Unit Rate &amp;', false)->assertSee('@Rs:528.00/kg', false)->assertSee('for 0.90kg', false)
            ->assertSee('Raw Material Part Number')->assertSee('1036001/03-M03006')->assertSee('A479 S316/316L W/CoCr-A, SA')
            ->assertSee('Annexure -2 : PO documents schedule')->assertSee('1023448 Iss.2 Plug, 2in')->assertSee('PTS020 Iss.3 PTS, Bar')->assertSee('W0102 Iss.1 Heat treatment')
            ->assertSee('Page 3 of 3');
    }
}
