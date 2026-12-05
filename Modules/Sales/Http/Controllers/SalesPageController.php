<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\UnitContext;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\Quote;
use Modules\Sales\Models\QuoteCustomer;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewDocuments;
use Modules\Sales\Services\PriceSheetService;
use Modules\Sales\Services\SerialNumberService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Page wrappers: layout + one Livewire component. Permissions are checked in the routes and the components. */
class SalesPageController extends Controller
{
    public function overview(): View
    {
        $orders = fn () => WorkOrder::query()->inCurrentUnit()->where('status', 'open');

        return view('sales::index', [
            'counts' => [
                'drafts' => Quote::query()->inCurrentUnit()->where('is_draft', true)->count(),
                'overdue' => Quote::query()->inCurrentUnit()->where('is_draft', false)->whereDoesntHave('workOrder')
                    ->whereNull('submission_date')->whereDate('due_date', '<', now())->count(),
                'cr_not_started' => $orders()->where(fn ($q) => $q->doesntHave('contractReview')
                    ->orWhereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::NEW)))->count(),
                'cr_draft' => $orders()->whereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::DRAFT))->count(),
                'cr_pending' => $orders()->whereHas('contractReview', fn ($c) => $c->where('stage', ContractReview::COMPLETED))->count(),
            ],
        ]);
    }

    public function quoteCustomers(): View
    {
        return view('sales::pages.quote-customers');
    }

    public function quoteCustomerCreate(): View
    {
        return view('sales::pages.quote-customer-form', ['quoteCustomer' => null]);
    }

    public function quoteCustomerEdit(QuoteCustomer $quoteCustomer): View
    {
        return view('sales::pages.quote-customer-form', ['quoteCustomer' => $quoteCustomer]);
    }

    public function quotes(): View
    {
        return view('sales::pages.quotes');
    }

    public function quoteCreate(): View
    {
        return view('sales::pages.quote-form', ['quote' => null]);
    }

    public function quoteEdit(Quote $quote): View
    {
        $this->sameUnit($quote->unit);

        return view('sales::pages.quote-form', ['quote' => $quote]);
    }

    public function acknowledgements(): View
    {
        return view('sales::pages.acknowledgements');
    }

    public function acknowledgementCreate(): View
    {
        return view('sales::pages.acknowledgement-form', ['workOrder' => null]);
    }

    public function acknowledgementEdit(WorkOrder $workOrder): View
    {
        $this->sameUnit($workOrder->unit);

        return view('sales::pages.acknowledgement-form', ['workOrder' => $workOrder]);
    }

    /** Printable order acknowledgement (browser Print / Save as PDF). */
    public function acknowledgementPrint(WorkOrder $workOrder, LookupService $lookups): View
    {
        $this->sameUnit($workOrder->unit);
        $workOrder->load('customer', 'endUser', 'lines', 'appEngineer');

        return view('sales::print.acknowledgement', [
            'wo' => $workOrder,
            'currency' => $lookups->metaField('currency', 'code')[$workOrder->currency_id] ?? '',
            'itemDesc' => $lookups->name('oa_item_desc', $workOrder->item_desc_id),
            'appEngineer' => $workOrder->appEngineer?->name,
        ]);
    }

    public function workOrders(): View
    {
        return view('sales::pages.work-orders');
    }

    public function contractReviews(): View
    {
        return view('sales::pages.contract-reviews');
    }

    public function contractReview(WorkOrder $workOrder): View
    {
        $this->sameUnit($workOrder->unit);

        return view('sales::pages.contract-review', ['workOrder' => $workOrder]);
    }

    /** The contract review documents chosen (?docs[]=cr&docs[]=oa ...), one printed page each, to save as one PDF. */
    public function contractReviewDocuments(WorkOrder $workOrder, Request $request, ContractReviewDocuments $documents): View
    {
        $this->sameUnit($workOrder->unit);
        abort_unless(ContractReviewDocuments::available($workOrder->contractReview), 404);
        $docs = array_values(array_intersect(array_keys(ContractReviewDocuments::DOCUMENTS), (array) $request->query('docs', array_keys(ContractReviewDocuments::DOCUMENTS))));
        abort_if($docs === [], 422, 'Choose at least one document.');

        return view('sales::print.contract-review-documents', $documents->data($workOrder) + ['docs' => $docs, 'autoPrint' => $request->boolean('print')]);
    }

    public function approvals(): View
    {
        return view('sales::pages.approvals');
    }

    /** Excel template for uploading line items (sheets BOM and SPARE, data from row 8). */
    public function serialTemplate(WorkOrder $workOrder, SerialNumberService $serials): StreamedResponse
    {
        $this->sameUnit($workOrder->unit);

        return $serials->templateResponse($workOrder);
    }

    /** Price verification sheet with the order's serial numbers and current prices. */
    public function priceTemplate(WorkOrder $workOrder, PriceSheetService $prices): StreamedResponse
    {
        $this->sameUnit($workOrder->unit);

        return $prices->templateResponse($workOrder);
    }

    private function sameUnit(int $unit): void
    {
        abort_unless($unit === app(UnitContext::class)->id(), 404);
    }
}
