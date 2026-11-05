<?php

namespace Tests\Feature\Sales;

use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Sales\Livewire\AcknowledgementForm;
use Modules\Sales\Livewire\ContractReviewForm;
use Modules\Sales\Livewire\QuoteCustomerForm;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewService;
use Modules\Sales\Services\SerialNumberService;
use Modules\Sales\Services\WorkOrderService;
use Modules\Sales\Support\Money;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SalesRulesTest extends SalesTestCase
{
    private function service(): ContractReviewService
    {
        return app(ContractReviewService::class);
    }

    // ---- Quote customer

    public function test_quote_customer_name_and_location_must_be_unique_and_category_is_fixed(): void
    {
        $existing = $this->quoteCustomer('Gamma', 'Pune');

        Livewire::test(QuoteCustomerForm::class)
            ->set('form.name', 'Gamma')->set('form.location', 'Pune')->set('form.category_id', 1)->set('form.customer_type_id', 1)
            ->set('contacts.0.name', 'X')->call('save')->assertHasErrors('form.name');

        Livewire::test(QuoteCustomerForm::class)
            ->set('form.name', 'Delta')->set('form.location', 'Pune')->set('form.category_id', 2)->set('form.customer_type_id', 1)
            ->set('contacts.0.name', 'X')->call('save')->assertHasErrors('form.customer_type_id'); // type of another category

        Livewire::test(QuoteCustomerForm::class, ['quoteCustomer' => $existing])
            ->set('form.category_id', 2)->set('form.location', 'Mumbai')->call('save')->assertHasNoErrors();
        $this->assertSame(1, $existing->fresh()->category_id);
        $this->assertSame('L1-0001', $existing->fresh()->code);
    }

    public function test_quote_customer_codes_run_per_type(): void
    {
        $this->assertSame('L1-0001', $this->quoteCustomer('A', 'X')->code);
        $this->assertSame('L1-0002', $this->quoteCustomer('B', 'X')->code);
    }

    // ---- Order acknowledgement / work order

    public function test_work_order_numbers_run_across_types_and_need_a_type_code(): void
    {
        $yy = now()->format('y');
        $this->assertSame("{$yy}0001VD", $this->workOrder()->wo_no);
        $this->assertSame("{$yy}0002SD", $this->workOrder(['wo_type_id' => 2, 'service_inhouse' => true, 'service_supplied_by_fcc' => true])->wo_no);

        $this->expectException(ValidationException::class);
        $this->workOrder(['wo_type_id' => 3]); // type without code
    }

    public function test_po_date_must_not_be_after_receipt_and_service_orders_need_location(): void
    {
        Livewire::test(AcknowledgementForm::class)
            ->set('form.wo_type_id', 2)->set('form.customer_id', $this->customer->id)->set('form.loi_no', 'L')
            ->set('form.customer_po_no', 'P')->set('form.customer_po_date', now()->addDay()->toDateString())
            ->set('form.currency_id', 1)->set('form.valve_qty', 1)->set('form.total_value', '10')
            ->call('save')
            ->assertHasErrors(['form.customer_po_date', 'form.service_inhouse', 'form.service_supplied_by_fcc']);
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_changed_po_is_kept_in_history_and_oa_can_be_reissued(): void
    {
        $wo = $this->workOrder();

        Livewire::test(AcknowledgementForm::class, ['workOrder' => $wo])
            ->set('form.customer_po_no', 'PO-2')->set('reissue', true)->call('save')->assertHasNoErrors();

        $wo->refresh();
        $this->assertSame('PO-2', $wo->customer_po_no);
        $this->assertSame(2, $wo->issue_no);
        $this->assertSame(['PO-1'], $wo->poHistory()->pluck('po_no')->all());
    }

    // ---- Serial numbers

    public function test_regenerating_updates_serials_and_released_serials_stay(): void
    {
        $wo = $this->workOrder();
        $cr = $this->service()->start($wo, $this->user);
        $this->service()->generateSerials($cr, $this->items(), $this->user);
        $first = $wo->lines()->first();

        $items = $this->items();
        $items[0]['description'] = 'Globe valve - revised';
        $result = $this->service()->generateSerials($cr->fresh(), $items, $this->user);
        $this->assertSame(['created' => 0, 'updated' => 3, 'removed' => 0], $result);
        $this->assertSame($first->id, $wo->lines()->first()->id);
        $this->assertSame('Globe valve - revised', $wo->lines()->first()->description);

        $first->forceFill(['rel_cr_issue' => 1])->save();
        $items[1]['item_no'] = 5; // spare renumbered: old serial 002 would be removed
        $this->expectException(ValidationException::class);
        $this->service()->generateSerials($cr->fresh(), [$items[1], ['item_no' => 9, 'kind' => 'valve', 'quantity' => 2, 'description' => 'x']], $this->user);
    }

    /** A row of the Valve_Spec BOM sheet, filled by header name. @param array<string, mixed> $values @return array<int, mixed> */
    private function bomRow(array $values): array
    {
        return array_map(fn ($header) => $values[$header] ?? null, config('fcc_sales_valve_sheet'));
    }

    private function saveBook(Spreadsheet $book): string
    {
        $path = tempnam(sys_get_temp_dir(), 'spec').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_valve_spec_sheet_upload_creates_serials_with_spec(): void
    {
        $wo = $this->workOrder(); // 2 valves + 1 spare
        $serials = app(SerialNumberService::class);
        $book = $serials->template($wo);
        $this->assertSame('Work Order No', $book->getSheetByName('BOM')->getCell('CA7')->getValue()); // same layout as the model file

        // Valve_Spec layout: one row per sheet number from row 8; the second row leaves Work Order No blank.
        $book->getSheetByName('BOM')->fromArray([
            $this->bomRow(['Sheet' => 1, 'Item No' => 10, 'Tag Number' => '70-PCV-10001A', 'Qty' => 1, 'Valve Model No' => '10112', 'SIZE' => 3,
                'Class' => 'ASME 300', 'Spec Rev' => 0, 'Body Style' => 'Globe', 'Body Material' => 'ASTM A216 WCB / WCC',
                'TRIM MATERIAL/DISC MATERIAL' => 'ASTM A479 S31600 / S31603+Stellite 6', 'CV' => 46.6, 'ACTUATOR TYPE' => 'Multi Spring & Diaphragm',
                'FAIL ACTION' => 'Air Fail Open', 'Work Order No' => $wo->wo_no]),
            $this->bomRow(['Sheet' => 2, 'Item No' => 20, 'Tag Number' => '70-LCV-10001', 'Qty' => 1, 'Valve Model No' => '10111', 'SIZE' => 1,
                'Class' => 'ASME 150', 'Body Style' => 'Globe', 'FAIL ACTION' => 'Air Fail Close']),
        ], null, 'A8');
        $book->getSheetByName('SPARE')->fromArray([3, 30, 'SP-1', 'Packing set', 1, 'SET', $wo->wo_no], null, 'A8');
        $path = $this->saveBook($book);

        $items = $serials->readExcel($wo, $path);
        $this->assertCount(3, $items);
        $cr = $this->service()->start($wo, $this->user);
        $this->service()->generateSerials($cr, $items, $this->user);

        $base = $wo->serialBase();
        $this->assertSame(["{$base}-001-001", "{$base}-002-001", "{$wo->wo_no}-003"], $wo->lines()->pluck('serial_no')->all());
        $first = $wo->lines()->first();
        $this->assertSame('70-PCV-10001A', $first->tag_no);
        $this->assertSame('ASME 300', $first->rating);
        $this->assertSame('10', $first->po_sl_no);
        $this->assertSame('Globe valve 3" ASME 300 with Multi Spring & Diaphragm actuator', $first->description);
        $this->assertSame('Air Fail Open', $first->spec['FAIL ACTION']);
        $this->assertEquals(46.6, $first->spec['CV']);

        // Uploading again updates the spec but keeps prices entered in the review
        $first->forceFill(['unit_price' => 125000])->save();
        $book->getSheetByName('BOM')->setCellValue('AF8', 'Air Fail Close');
        $result = $this->service()->generateSerials($cr->fresh(), $serials->readExcel($wo, $this->saveBook($book)), $this->user);
        $this->assertSame(['created' => 0, 'updated' => 3, 'removed' => 0], $result);
        $this->assertSame('125000.00', (string) $first->fresh()->unit_price);
        $this->assertSame('Air Fail Close', $first->fresh()->spec['FAIL ACTION']);
    }

    public function test_valve_spec_sheet_for_another_order_is_rejected(): void
    {
        $wo = $this->workOrder();
        $book = app(SerialNumberService::class)->template($wo);
        $book->getSheetByName('BOM')->fromArray([$this->bomRow(['Sheet' => 1, 'Qty' => 2, 'Work Order No' => '260101EX'])], null, 'A8');

        try {
            app(SerialNumberService::class)->readExcel($wo, $this->saveBook($book));
            $this->fail('A sheet for another work order must be rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('expected '.$wo->wo_no, $e->errors()['upload'][0]);
        }
    }

    // ---- Contract review workflow

    public function test_complete_needs_every_section(): void
    {
        $wo = $this->workOrder();
        $cr = $this->service()->start($wo, $this->user);
        $this->service()->generateSerials($cr, $this->items(), $this->user);

        try {
            $this->service()->complete($cr->fresh(), 'Issue 1', $this->user);
            $this->fail('Completion should be refused.');
        } catch (ValidationException $e) {
            $text = implode(' | ', $e->errors()['sections']);
            foreach (['1f', '2a', '3a', '4aCT', '4bST', '4b'] as $code) {
                $this->assertStringContainsString($code, $text);
            }
        }
    }

    public function test_milestones_must_total_100_percent(): void
    {
        $cr = $this->readyReview($this->workOrder());
        $cr = $this->service()->saveDraft($cr, [], ['milestones' => [['milestone_id' => 1, 'percent' => 40]]], [], [], $this->user);

        $this->assertArrayHasKey('4aCT', $this->service()->problems($cr));
    }

    public function test_rework_returns_to_draft_with_reason(): void
    {
        $cr = $this->service()->complete($this->readyReview($this->workOrder()), 'Issue 1', $this->user);

        Livewire::test(ContractReviewForm::class, ['workOrder' => $cr->workOrder])
            ->call('returnForRework')->assertHasErrors('reworkReason')
            ->set('reworkReason', 'Check LD clause')->call('returnForRework')->assertHasNoErrors();

        $cr->refresh();
        $this->assertSame(ContractReview::DRAFT, $cr->stage);
        $this->assertTrue($cr->rework);
        $this->assertSame('Check LD clause', $cr->rework_reason);
    }

    public function test_approval_needs_approve_permission(): void
    {
        $cr = $this->service()->complete($this->readyReview($this->workOrder()), 'Issue 1', $this->user);
        $this->loginAs($this->userWith('sales.croe.view', 'sales.croe.update'));

        Livewire::test(ContractReviewForm::class, ['workOrder' => $cr->workOrder])->call('approve')->assertForbidden();
        $this->get(route('sales.croe.approvals'))->assertForbidden();
    }

    public function test_amendment_must_name_changed_sections(): void
    {
        $cr = $this->service()->approve($this->service()->complete($this->readyReview($this->workOrder()), 'Issue 1', $this->user), $this->user);
        $cr = $this->service()->amend($cr, $this->user);

        $this->expectException(ValidationException::class);
        $this->service()->complete($cr, 'Something changed', $this->user);
    }

    public function test_clear_draft_removes_new_review_or_restores_last_issue(): void
    {
        // Never approved: review and serials go
        $wo = $this->workOrder();
        $cr = $this->readyReview($wo);
        $this->assertNull($this->service()->discardDraft($cr, $this->user));
        $this->assertNull($wo->contractReview()->first());
        $this->assertSame(0, $wo->lines()->count());

        // Amendment: back to the approved values
        $wo2 = $this->workOrder();
        $cr = $this->service()->approve($this->service()->complete($this->readyReview($wo2), 'Issue 1', $this->user), $this->user);
        $approvedCdd = $wo2->lines()->first()->cdd->toDateString();
        $cr = $this->service()->amend($cr, $this->user);
        $lines = $wo2->lines()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['cdd' => now()->addYear()->toDateString()]])->all();
        $cr = $this->service()->saveDraft($cr, ['price_basis_id' => 2], ['legalItems' => []], $lines, ['3a'], $this->user);

        $restored = $this->service()->discardDraft($cr, $this->user);
        $this->assertSame(ContractReview::APPROVED, $restored->stage);
        $this->assertSame(1, $restored->price_basis_id);
        $this->assertCount(1, $restored->legalItems);
        $this->assertSame($approvedCdd, $wo2->lines()->first()->cdd->toDateString());
    }

    public function test_save_is_refused_when_someone_else_saved_first(): void
    {
        $wo = $this->workOrder();
        $cr = $this->service()->start($wo, $this->user);
        $component = Livewire::test(ContractReviewForm::class, ['workOrder' => $wo]);

        $this->travel(5)->seconds();
        $this->service()->saveDraft($cr->fresh(), ['legal_notes' => 'colleague'], [], [], [], $this->user);

        $component->set('form.legal_notes', 'mine')->call('save')->assertHasErrors('conflict');
        $this->assertSame('colleague', $cr->fresh()->legal_notes);
    }

    public function test_other_units_documents_are_not_visible(): void
    {
        $other = app(WorkOrderService::class)->create([
            'wo_type_id' => 1, 'wo_date' => now()->toDateString(), 'issue_date' => now()->toDateString(),
            'customer_id' => $this->customer->id, 'loi_no' => 'L', 'customer_po_no' => 'P', 'customer_po_date' => now()->toDateString(),
            'po_receipt_date' => now()->toDateString(), 'currency_id' => 1, 'total_value' => 1, 'app_engineer_id' => $this->user->id,
        ], $this->user, 2);

        $this->get(route('sales.oa.edit', $other))->assertNotFound();
        $this->get(route('sales.croe.show', $other))->assertNotFound();
        $this->get(route('sales.oa.index'))->assertDontSee($other->wo_no);
    }

    public function test_money_is_exact_and_indian_formatted(): void
    {
        $this->assertSame('0.30', Money::sum(['0.1', '0.2']));
        $this->assertSame('180000.90', Money::lineValue('2', '100000.50', '10'));
        $this->assertSame('12,34,56,789.50', Money::format('123456789.5'));
    }
}
