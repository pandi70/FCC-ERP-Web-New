<?php

namespace Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\PdfRenderer;
use App\Support\UnitContext;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Bom\Services\DocumentSchedule;
use Modules\Core\Services\LookupService;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Models\SupplierPrice;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Page wrappers: layout + one Livewire component. Permissions are checked in the routes and the components. */
class PurchasePageController extends Controller
{
    public function suppliers(): View
    {
        return view('purchase::pages.page', ['title' => 'Suppliers', 'component' => 'purchase.supplier-list', 'params' => []]);
    }

    public function supplierForm(?Supplier $supplier = null): View
    {
        $supplier = $supplier?->exists ? $supplier : null; // the /new route has no record

        return view('purchase::pages.page', ['title' => $supplier ? "Supplier {$supplier->code}" : 'New supplier',
            'component' => 'purchase.supplier-form', 'params' => ['supplier' => $supplier]]);
    }

    public function prices(): View
    {
        return view('purchase::pages.page', ['title' => 'Supplier Price & Leadtime', 'component' => 'purchase.price-list', 'params' => []]);
    }

    public function priceForm(?SupplierPrice $price = null): View
    {
        $price = $price?->exists ? $price : null; // the /new route has no record

        return view('purchase::pages.page', ['title' => $price ? 'Modify supplier price' : 'New supplier price', 'component' => 'purchase.price-form', 'params' => ['price' => $price]]);
    }

    public function orders(): View
    {
        return view('purchase::pages.page', ['title' => 'Purchase Orders', 'component' => 'purchase.order-list', 'params' => []]);
    }

    public function order(PurchaseOrder $order): View
    {
        $this->sameUnit($order->unit);

        return view('purchase::pages.page', ['title' => "PO {$order->po_no}", 'component' => 'purchase.order-view', 'params' => ['order' => $order]]);
    }

    public function orderForm(?PurchaseOrder $order = null): View
    {
        $order = $order?->exists ? $order : null; // the /new route has no record
        if ($order) {
            $this->sameUnit($order->unit);
        }

        return view('purchase::pages.page', ['title' => $order ? ($order->editable() ? "Modify PO {$order->po_no}" : "Amend PO {$order->po_no}") : 'New purchase order',
            'component' => 'purchase.order-form', 'params' => ['order' => $order]]);
    }

    public function approvals(): View
    {
        return view('purchase::pages.page', ['title' => 'PO Approval', 'component' => 'purchase.order-approvals', 'params' => []]);
    }

    /** A screen that is just its Livewire component. */
    public function screen(string $title, string $component): View
    {
        return view('purchase::pages.page', ['title' => $title, 'component' => $component, 'params' => []]);
    }

    /** Printable request for quotation. */
    public function printRfq(int $rfq): View
    {
        $row = DB::table('pur_rfqs')->where('unit', app(UnitContext::class)->id())->find($rfq) ?? abort(404);

        return view('purchase::print.rfq', [
            'rfq' => $row, 'supplier' => Supplier::findOrFail($row->supplier_id),
            'lines' => DB::table('pur_rfq_lines')->leftJoin('bom_part_numbers', 'bom_part_numbers.part_number', '=', 'pur_rfq_lines.part_number')
                ->where('rfq_id', $rfq)->orderBy('line_no')->get(['pur_rfq_lines.*', 'bom_part_numbers.description']),
        ]);
    }

    /** The printable purchase order as a PDF file download, named after the PO number. */
    public function pdf(PurchaseOrder $order, LookupService $lookups, DocumentSchedule $documents, PdfRenderer $renderer): Response
    {
        $html = $this->print($order, $lookups, $documents)->with('pdf', true)->render();

        try {
            $bytes = $renderer->fromHtml($html);
        } catch (RuntimeException $e) {
            report($e);

            return redirect()->route('purchase.orders.print', $order)->with('error', $e->getMessage());
        }

        return response($bytes, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="PO-'.str_replace(['/', '\\'], '-', $order->po_no).'.pdf"']);
    }

    /** Printable purchase order (browser Print / Save as PDF). */
    public function print(PurchaseOrder $order, LookupService $lookups, DocumentSchedule $documents): View
    {
        $this->sameUnit($order->unit);
        $order->load('supplier.contacts', 'lines', 'approver', 'creator');

        $currency = $lookups->metaField('currency', 'code')[$order->currency_id] ?? '';
        $rate = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $gst = (float) $order->igst > 0 ? 'IGST @ '.$rate($order->igst).'%'
            : implode(' and ', array_filter([(float) $order->sgst > 0 ? 'SGST @ '.$rate($order->sgst).'%' : null, (float) $order->cgst > 0 ? 'CGST @ '.$rate($order->cgst).'%' : null]));
        $withValue = fn (?string $name, $value) => trim(($name ?? '').((float) $value > 0 ? ' ('.$currency.' '.number_format((float) $value, 2, '.', '').')' : ''));
        $company = config('fcc.company');
        $employee = fn (?string $code) => $code ? DB::table('employees')->where('empcode', $code)->first() : null;
        $contactEmail = $order->supplier->contacts->first(fn ($c) => str_contains((string) $c->email, '@'))?->email;

        return view('purchase::print.order', [
            'po' => $order, 'currency' => $currency, 'company' => $company,
            'vendorEmail' => $contactEmail ?: $order->supplier->email,
            // Commercial terms in the order of the FCC PO format (FR/PU/001)
            'terms' => [
                'Price Basis' => trim(($lookups->name('price_basis', $order->price_basis_id) ?? '').' '.$order->price_basis_location),
                'P & F' => $withValue($lookups->name('misc_expense', $order->packing_id), $order->packing_value),
                'IGST / CGST / SGST' => $gst !== '' ? $gst : 'Not Applicable',
                'TCS' => (float) $order->tcs > 0 ? 'TCS @ '.$rate($order->tcs).'%' : null,
                'Transit Insurance' => $lookups->name('misc_expense', $order->insurance_id),
                'Payment Terms' => $lookups->name('payment_terms', $order->payment_terms_id),
            ],
            'invoiceTo' => [$company['name'], implode(' ', $company['address'])],
            'shipTo' => [$order->ship_company, trim($order->ship_address1.' '.$order->ship_address2),
                trim($order->ship_city.($order->ship_pincode ? '-'.$order->ship_pincode : '').','.$order->ship_state.','.$order->ship_country, ',')],
            'moreTerms' => array_filter([
                'Freight Charges' => $withValue($lookups->name('misc_expense', $order->freight_id), $order->freight_value),
                'Freight Forwarder' => $order->freight_forwarder,
                'Mode of Transport' => $order->mode_of_transport ?: null,
                'Delivery Point' => (string) $order->place_of_delivery,
                'Test Certificates' => (string) $order->test_certificate,
                'Despatch Instructions' => $order->despatch_instruction ?: null,
                'Special Instructions' => (string) $order->special_instruction,
            ], fn ($v) => $v !== null),
            'preparedBy' => $employee($order->created_by_code ?: $order->creator?->empcode),
            'approvedBy' => $employee($order->approved_by_code ?: $order->approver?->empcode),
            'amendReason' => $order->amend_reason_code ? DB::table('pur_amend_reasons')->where('code', $order->amend_reason_code)->value('description') : null,
        ] + $this->printSchedules($order, $documents));
    }

    /**
     * Annexure-1 (items, with the raw material of direct P parts) and Annexure-2 (reference documents in force on the
     * PO / amendment date), split into pages.
     *
     * @return array<string, mixed>
     */
    private function printSchedules(PurchaseOrder $order, DocumentSchedule $documents): array
    {
        $partNumbers = $order->lines->pluck('part_number')->merge($order->lines->pluck('rm_part_numbers')->flatten()->filter())->unique()->values();
        // part number => [description (material grade on its second line), uom]
        $parts = DB::table('bom_part_numbers')->whereIn('part_number', $partNumbers)->get(['part_number', 'description', 'uom'])
            ->keyBy('part_number')->map(fn ($p) => ['description' => (string) $p->description, 'uom' => (string) $p->uom]);

        // Annexure-1 pages: rows are taller with raw material blocks, so pages are filled by estimated height
        $itemPages = [[]];
        $used = 0;
        foreach ($order->lines as $line) {
            $height = 4 + 4 * count($line->rm_part_numbers ?? []);
            if ($used + $height > 46 && $itemPages[array_key_last($itemPages)] !== []) {
                $itemPages[] = [];
                $used = 0;
            }
            $itemPages[array_key_last($itemPages)][] = $line;
            $used += $height;
        }

        // Annexure-2: each item's part and raw material parts with their documents, issue as on the PO (amendment) date
        $asOn = $order->amended_on ?? $order->po_date;
        $docRows = [];
        $issues = [];
        foreach ($order->lines as $line) {
            foreach ([$line->part_number, ...($line->rm_part_numbers ?? [])] as $part) {
                foreach ($documents->documentsFor($part) as $ref) {
                    $doc = $issues[$ref] ??= $documents->issueOn($ref, $asOn);
                    $docRows[] = ['item' => $line->line_no, 'part' => $part,
                        'document' => trim($ref.($doc['issue'] !== null ? ' Iss.'.$doc['issue'] : '').' '.$doc['description'])];
                }
            }
        }

        return ['parts' => $parts, 'itemPages' => $itemPages, 'docPages' => array_chunk($docRows, 13), 'docsAsOn' => $asOn];
    }

    private function sameUnit(int $unit): void
    {
        abort_unless($unit === app(UnitContext::class)->id(), 404);
    }
}
