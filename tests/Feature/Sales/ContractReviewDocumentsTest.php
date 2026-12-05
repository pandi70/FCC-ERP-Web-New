<?php

namespace Tests\Feature\Sales;

use Modules\Sales\Services\ContractReviewService;

class ContractReviewDocumentsTest extends SalesTestCase
{
    public function test_documents_are_not_available_until_the_review_is_completed(): void
    {
        $wo = $this->workOrder();
        $this->readyReview($wo);

        $this->get(route('sales.croe.documents', $wo))->assertNotFound();
        $this->get(route('sales.croe.show', ['workOrder' => $wo, 'mode' => 'view']))->assertDontSee('fa-download"></i> Download reports</button>', false);
    }

    public function test_completed_review_prints_all_eight_documents(): void
    {
        $wo = $this->workOrder();
        app(ContractReviewService::class)->complete($this->readyReview($wo), 'Issue 1', $this->user);

        $html = $this->get(route('sales.croe.documents', $wo))->assertOk()
            ->assertSee('Contract Review')->assertSee('Order Acceptance')->assertSee('Product Specification List')
            ->assertSee('Annexure -4')->assertSee('PED category III certificate')->assertSee("{$wo->wo_no}/CR")
            ->assertDontSee('window.print(), 300', false)
            ->getContent();
        $this->assertSame(8, substr_count($html, 'class="page'));

        $this->get(route('sales.croe.show', ['workOrder' => $wo, 'mode' => 'view']))->assertSee('fa-download"></i> Download reports</button>', false);
    }

    public function test_selected_documents_only_and_print_mode(): void
    {
        $wo = $this->workOrder();
        $service = app(ContractReviewService::class);
        $service->approve($service->complete($this->readyReview($wo), 'Issue 1', $this->user), $this->user);

        $html = $this->get(route('sales.croe.documents', ['workOrder' => $wo, 'docs' => ['oa', 'psl', 'bogus'], 'print' => 1]))->assertOk()
            ->assertSee('window.print(), 300', false)->getContent();
        $this->assertSame(2, substr_count($html, 'class="page'));

        $this->get(route('sales.croe.documents', ['workOrder' => $wo, 'docs' => ['bogus']]))->assertStatus(422);
    }

    public function test_documents_need_the_view_right(): void
    {
        $wo = $this->workOrder();
        app(ContractReviewService::class)->complete($this->readyReview($wo), 'Issue 1', $this->user);

        $this->loginAs($this->userWith('core.customers.view'));
        $this->get(route('sales.croe.documents', $wo))->assertForbidden();
    }
}
