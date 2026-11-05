<?php

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Modules\Core\Models\Customer;
use Modules\Sales\Livewire\AcknowledgementForm;
use Modules\Sales\Livewire\ContractReviewForm;
use Modules\Sales\Livewire\ContractReviewList;
use Modules\Sales\Livewire\QuoteCustomerForm;
use Modules\Sales\Livewire\QuoteForm;
use Modules\Sales\Mail\ContractReviewReleased;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\Quote;
use Modules\Sales\Models\QuoteCustomer;
use Modules\Sales\Models\WorkOrder;

/**
 * CR Rev 4.4 chapter 2 through the real screens:
 * quote customer -> quote (draft, save, revision) -> order acknowledgement (WO) ->
 * contract review (serials, sections, complete) -> approval -> amendment -> issue 2.
 */
class SalesFlowTest extends SalesTestCase
{
    public function test_quote_customer_to_approved_contract_review(): void
    {
        Mail::fake();
        config(['fcc_sales.cr_release_notify' => ['engineering@fcc.example']]);
        $yy = now()->format('y');

        // ---- 2.1.1 Quote customer: code from customer type, at least one contact
        Livewire::test(QuoteCustomerForm::class)
            ->set('form.name', 'Beta Petrochem')->set('form.location', 'Jamnagar')
            ->set('form.category_id', 1)->set('form.customer_type_id', 1)
            ->call('removeContact', 0)
            ->call('save')->assertHasErrors('contacts');
        Livewire::test(QuoteCustomerForm::class)
            ->set('form.name', 'Beta Petrochem')->set('form.location', 'Jamnagar')
            ->set('form.category_id', 1)->set('form.customer_type_id', 1)
            ->set('contacts.0.name', 'Mr. Shah')
            ->call('save')->assertHasNoErrors();
        $qc = QuoteCustomer::firstOrFail();
        $this->assertSame('L1-0001', $qc->code);

        // ---- 2.2 Quote register: draft without validation, then confirmed save gives Q+YY+5 digits
        Livewire::test(QuoteForm::class)
            ->assertSet('form.due_date', now()->addDays(2)->toDateString()) // receipt + 2 days
            ->set('form.project', 'Cracker revamp')
            ->call('saveDraft')->assertHasNoErrors();
        $quote = Quote::firstOrFail();
        $this->assertTrue($quote->is_draft);
        $this->assertNull($quote->quote_no);

        Livewire::test(QuoteForm::class, ['quote' => $quote])
            ->call('save')->assertHasErrors(['form.customer_id', 'form.proposal_type_id', 'form.epc_id']);

        Livewire::test(QuoteForm::class, ['quote' => $quote])
            ->set('form.proposal_type_id', 2)->set('form.customer_id', $qc->id)->set('form.epc_na', true)->set('form.end_user_tba', true)
            ->set('form.trade_type_id', 1)->set('form.enquiry_type_id', 1)->set('form.mode_of_enquiry_id', 1)
            ->set('form.customer_enquiry_ref', 'RFQ-501')->set('form.enquiry_status_id', 2)->set('form.currency_id', 1)
            ->set('form.total_value', '300000')->set('form.valve_line_items', 1)->set('form.spare_line_items', 1)
            ->set('form.valve_qty', 2)->set('form.spare_qty', 1)
            ->call('addPaymentTerm')->set('paymentTerms.0.payment_term_id', 1)->set('paymentTerms.0.percent', '30')
            ->call('addPaymentTerm')->set('paymentTerms.1.payment_term_id', 2)->set('paymentTerms.1.percent', '70')
            ->call('addSeries')->set('series.0.series_id', 1)->set('series.0.quantity', 2)
            ->set('certifications', ['ped'])
            ->call('save')->assertHasNoErrors();
        $quote->refresh();
        $this->assertFalse($quote->is_draft);
        $this->assertSame("Q{$yy}00001", $quote->quote_no);
        $this->assertCount(2, $quote->paymentTerms);

        Livewire::test(QuoteForm::class, ['quote' => $quote])
            ->set('form.total_value', '290000')->set('revisionNote', 'Discount after negotiation')
            ->call('save')->assertHasNoErrors();
        $rev = $quote->revisions()->firstOrFail();
        $this->assertSame(1, $rev->revision_no);
        $this->assertEquals(300000, (float) $rev->snapshot['total_value']);

        // ---- 2.3 Order acknowledgement: values from the quote, quote customer registered as customer master
        $oa = Livewire::withQueryParams(['quote' => $quote->id])->test(AcknowledgementForm::class)
            ->assertSet('form.valve_qty', 2)->assertSet('form.spare_qty', 1)->assertSet('form.project', 'Cracker revamp')
            ->assertSet('form.customer_id', '')
            ->call('registerFromQuote', 'customer');
        $registered = Customer::where('company_name', 'Beta Petrochem')->firstOrFail();
        $oa->assertSet('form.customer_id', $registered->id)
            ->set('form.wo_type_id', 1)->set('form.loi_no', 'LOI/88')->set('form.customer_po_no', 'PO/4500999')
            ->set('form.customer_po_date', now()->subDay()->toDateString())
            ->call('save')->assertHasNoErrors();

        $wo = WorkOrder::firstOrFail();
        $this->assertSame("{$yy}0001VD", $wo->wo_no);
        $this->assertSame($wo->id, $quote->fresh()->work_order_id);
        $this->assertSame($registered->id, $qc->fresh()->customer_id);

        // ---- 2.4 Contract review: start from the New list, generate serial numbers
        Livewire::test(ContractReviewList::class)->assertSee($wo->wo_no)->call('start', $wo->id);
        $form = Livewire::test(ContractReviewForm::class, ['workOrder' => $wo])->assertSet('readOnly', false);

        $form->set('items', [['item_no' => 1, 'kind' => 'valve', 'quantity' => 3, 'description' => 'Globe valve', 'uom' => 'NOS', 'unit_price' => '100000']])
            ->call('generateSerials')->assertHasErrors('items'); // 3 valves vs OA 2
        $form->set('items', [
            ['item_no' => 1, 'kind' => 'valve', 'quantity' => 2, 'tag_no' => 'FV-1', 'description' => 'Globe valve 4" #300', 'uom' => 'NOS', 'unit_price' => '100000', 'discount_pct' => '5'],
            ['item_no' => 2, 'kind' => 'spare', 'quantity' => 1, 'part_no' => 'SP-77', 'description' => 'Trim set', 'uom' => 'SET', 'unit_price' => '100000', 'discount_pct' => '0'],
        ])->call('generateSerials')->assertHasNoErrors();
        // Valves: WO number part (without type code) - sheet - unit; spare: full WO number - sheet
        $base = $wo->serialBase();
        $this->assertSame("{$yy}0001", $base);
        $this->assertSame(["{$base}-001-001", "{$base}-001-002", "{$wo->wo_no}-002"], $wo->lines()->pluck('serial_no')->all());
        $this->assertSame(ContractReview::DRAFT, $wo->contractReview->fresh()->stage);

        // Save draft: ticked section 2a (legal) is checked and reported, but the draft is kept
        $form->set('changedSections', ['2a'])->call('save')->assertHasErrors('sections');

        // Fill every section, then complete
        $lineIds = $wo->lines()->pluck('id');
        $form->set('form.gad_template', 'fcc')->set('form.gad_views_id', 1)
            ->set('legalFlags', ['ped'])->call('addRow', 'legalItems')->set('rows.legalItems.0.requirement', 'PED cat. III')
            ->set('form.payment_terms_id', 1)->set('form.price_basis_id', 1)->set('form.delivery_terms_id', 2)
            ->set('form.packing_preservation_id', 1)
            ->call('addRow', 'milestones')->set('rows.milestones.0.milestone_id', 1)->set('rows.milestones.0.percent', '30')
            ->call('addRow', 'milestones')->set('rows.milestones.1.milestone_id', 2)->set('rows.milestones.1.percent', '70')
            ->call('addRow', 'documents')->set('rows.documents.0.doc_ref_no', 'CUST-SPEC-01')->set('rows.documents.0.issue_no', 2)
            ->call('applyCddToAll', now()->addMonths(5)->toDateString())
            ->set('completeNote', 'First issue')
            ->call('complete')->assertHasNoErrors();
        $cr = ContractReview::firstOrFail();
        $this->assertSame(ContractReview::COMPLETED, $cr->stage);
        $this->assertSame('First issue', $cr->completion_remarks);
        // Starting the review defaulted ship-to "A" and bill / sold to the order's customer.
        $this->assertSame(['A' => $registered->id], $cr->shipTo()->pluck('customer_id', 'code')->all());
        $this->assertSame($registered->id, $cr->bill_to_id);

        // ---- Approval: approve and release issue 1
        $this->get(route('sales.croe.approvals'))->assertOk()->assertSee($wo->wo_no);
        Livewire::test(ContractReviewForm::class, ['workOrder' => $wo])->call('approve')->assertHasNoErrors();
        $cr->refresh();
        $this->assertSame(ContractReview::APPROVED, $cr->stage);
        $this->assertSame(1, $cr->issue_no);
        $issue1 = $cr->revisions()->firstOrFail();
        $this->assertSame('New', $issue1->clauses);
        $this->assertSame($this->user->id, $issue1->prepared_by);
        $this->assertCount(3, $issue1->snapshot['lines']);
        $this->assertSame([1], $wo->lines()->distinct()->pluck('rel_cr_issue')->all());
        Mail::assertSent(ContractReviewReleased::class);

        // Approved: OA quantities are frozen
        Livewire::test(AcknowledgementForm::class, ['workOrder' => $wo])->set('form.valve_qty', 3)->call('save')->assertHasErrors('valve_qty');

        // ---- Amendment: change the CDD (section 3a), complete, approve -> issue 2 with clause 3a
        $newCdd = now()->addMonths(6)->toDateString();
        Livewire::test(ContractReviewForm::class, ['workOrder' => $wo])->call('amend')
            ->set('changedSections', ['3a'])->call('applyCddToAll', $newCdd)
            ->set('completeNote', 'Delivery moved by customer')->call('complete')->assertHasNoErrors()
            ->call('approve')->assertHasNoErrors();
        $cr->refresh();
        $this->assertSame(2, $cr->issue_no);
        $this->assertSame('3a', $cr->revisions()->first()->clauses);
        $this->assertSame($newCdd, $wo->lines()->first()->cdd->toDateString());

        // ---- Print OA with serial numbers; every page renders
        $this->get(route('sales.oa.print', $wo))->assertOk()->assertSee($wo->wo_no)->assertSee('PO/4500999')->assertSee("{$base}-001-002");
        foreach (['sales.index', 'sales.quote-customers.index', 'sales.quotes.index', 'sales.oa.index', 'sales.work-orders.index', 'sales.croe.index', 'sales.croe.approvals'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('sales.croe.show', $wo))->assertOk()->assertSee('Approved');
    }
}
