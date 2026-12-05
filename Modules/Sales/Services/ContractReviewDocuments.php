<?php

namespace Modules\Sales\Services;

use App\Models\User;
use Modules\Core\Models\Customer;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;

/**
 * The documents printed from a completed contract review, as the old system gave them:
 * Contract Review (FR/AE/007), its Annexures 1-4, Order Acceptance (FR/AE/011) with its Annexure 1, and the Product Specification List.
 */
class ContractReviewDocuments
{
    public const DOCUMENTS = [
        'cr' => 'Contract Review',
        'cr_a1' => 'CR Annexure 1: Technical Requirements',
        'cr_a2' => 'CR Annexure 2: CDD as per PO, Equivalent Ex-Works CDD',
        'cr_a3' => 'CR Annexure 3: Commercial and Shipping Information',
        'cr_a4' => 'CR Annexure 4: Legal and Other Applicable Requirements',
        'oa' => 'Order Acceptance',
        'oa_a1' => 'OA Annexure 1: Manufacturing Schedule',
        'psl' => 'Product Specification List',
    ];

    public function __construct(private LookupService $lookups) {}

    /** Documents can be printed once the review is completed (and after approval). */
    public static function available(?ContractReview $cr): bool
    {
        return $cr !== null && in_array($cr->stage, [ContractReview::COMPLETED, ContractReview::APPROVED], true);
    }

    /** Everything the documents print. @return array<string, mixed> */
    public function data(WorkOrder $wo): array
    {
        $wo->loadMissing(['customer', 'endUser', 'lines', 'quote', 'contractReview.designStds', 'contractReview.requirements', 'contractReview.csp',
            'contractReview.legalItems', 'contractReview.milestones', 'contractReview.shipTo', 'contractReview.documents', 'contractReview.revisions']);
        $cr = $wo->contractReview;
        $n = fn (string $list, $id) => $id ? $this->lookups->name($list, (int) $id) : null;
        $issue = max(1, (int) $cr->issue_no + ($cr->stage === ContractReview::APPROVED ? 0 : 1));
        $issueDate = $cr->revisions->firstWhere('issue_no', $cr->issue_no)?->issue_date ?? $cr->cr_date;
        $withPlace = fn ($name, $place) => trim(implode(', ', array_filter([$name, $place])));
        $customer = fn ($c) => $c ? array_values(array_filter([$c->company_name, $c->address1, $c->address2, trim(implode(', ', array_filter([$c->city, $c->state, $c->country])).($c->pincode ? ' - '.$c->pincode : ''))])) : [];
        $users = User::query()->whereIn('id', array_filter([$wo->contract_engineer_id]))->pluck('name', 'id');

        $ld = [];
        if ($cr->ld_supply_undelivered !== null || $cr->ld_supply_full_order !== null) {
            $ld[] = 'For Supply @ '.$this->pct($cr->ld_supply_undelivered ?? $cr->ld_supply_full_order).'% per week to a max. limit of '.$this->pct($cr->ld_supply_limit).'% applicable on '
                .($cr->ld_supply_undelivered !== null ? 'undelivered portion' : 'full order value');
        }
        if ($cr->ld_doc_undelivered !== null || $cr->ld_doc_full_order !== null) {
            $ld[] = 'For Documents @ '.$this->pct($cr->ld_doc_undelivered ?? $cr->ld_doc_full_order).'% per week to a max. limit of '.$this->pct($cr->ld_doc_limit).'% applicable on '
                .($cr->ld_doc_undelivered !== null ? 'undelivered portion' : 'full order value');
        }
        $bg = fn ($id, $expiry) => $n('cr_app_specify', $id) ? $n('cr_app_specify', $id).($expiry ? ', expires '.$expiry->format('d-M-Y') : '') : 'N/A';
        $shipTo = $cr->shipTo->first();

        return [
            'wo' => $wo,
            'cr' => $cr,
            'issue' => $issue,
            'issueDate' => $issueDate,
            'crRef' => "{$wo->wo_no}/CR",
            'currency' => $this->lookups->metaField('currency', 'code')[$wo->currency_id] ?? '',
            'region' => $n('sales_region', $wo->region_id),
            'industry' => $n('industry', $wo->industry_id),
            'contractEngineer' => $users[$wo->contract_engineer_id] ?? null,
            'quoteRef' => $wo->quote?->displayNo(),
            'deliveryTerms' => $withPlace($n('price_basis', $cr->delivery_terms_id), $cr->delivery_terms_location) ?: 'N/A',
            'commercial' => [
                'Terms for Basic Price' => $withPlace($n('price_basis', $cr->price_basis_id), $cr->price_basis_location),
                'Delivery terms' => $withPlace($n('price_basis', $cr->delivery_terms_id), $cr->delivery_terms_location),
                'Payment Terms' => $n('payment_terms', $cr->payment_terms_id),
                'Warranty Period' => $n('cr_warranty', $cr->warranty_id),
                'Delay Penalty (LD)' => $ld ? 'Applicable' : 'N/A',
                'Payment Risk' => $n('payment_risk', $cr->payment_risk_id),
                'Credit Block' => $n('croe_credit_block', $cr->credit_block_id),
                'Retention' => $n('retention_payment', $cr->retention_payment_id),
                'ABG' => $bg($cr->advance_bg_id, $cr->advance_bg_expiry),
                'PBG' => $bg($cr->performance_bg_id, $cr->performance_bg_expiry),
                'CPBG' => $bg($cr->cpbg_id, $cr->cpbg_expiry),
                'Packing & Forwarding' => $n('misc_expense', $cr->packing_forwarding_id),
                'Freight Charges' => $n('misc_expense', $cr->freight_id),
            ],
            'shipment' => [
                'Port of Discharge' => $cr->port_of_discharge, 'Final Destination' => $cr->final_destination,
                'Shipping Invoice' => $n('cr_applicable', $cr->shipping_invoice_id), 'Certificate of Origin' => $n('cr_applicable', $cr->cert_of_origin_id),
                'Freight Forwarder' => $cr->freight_forwarder, 'Insurance' => $n('misc_expense', $cr->insurance_id),
                'Packing and Preservation' => $n('cr_packing_preservation', $cr->packing_preservation_id), 'Fumigation' => $n('cr_applicable', $cr->fumigation_id),
                'Partial Shipment' => $n('cr_applicable', $cr->partial_shipment_id).($cr->no_of_shipments ? " ({$cr->no_of_shipments} shipments)" : ''),
            ],
            'milestones' => $cr->milestones->values()->map(fn ($m, $i) => ['code' => 'MP'.($i + 1), 'stage' => $n('milestone_payment', $m->milestone_id), 'percent' => $this->pct($m->percent)]),
            'ld' => $ld,
            'standards' => $cr->designStds->map(fn ($d) => [$n('cr_valve_style', $d->valve_style_id), $n('croe_design_std', $d->design_std_id), $n('croe_end_con_std', $d->end_con_std_id), $n('croe_f2f_std', $d->f2f_std_id)]),
            'notes' => $cr->requirements->where('type', 'non_standard')->values(),
            'deviations' => $cr->requirements->where('type', 'deviation')->map(fn ($r) => trim(($n('croe_dev_category', $r->category_id) ? $n('croe_dev_category', $r->category_id).': ' : '').$r->description))->values(),
            'unstated' => $cr->requirements->where('type', 'unstated')->pluck('description')->values(),
            'gad' => ['template' => $cr->gad_template === 'customer' ? 'Customer' : ($cr->gad_template ? 'FCC' : null), 'views' => $n('croe_views', $cr->gad_views_id)],
            'productCategories' => $this->lookups->metaField('croe_product_category', 'name'),
            'legalFlags' => config('fcc_sales.legal_flags'),
            'documents' => $cr->documents->map(fn ($d) => ['desc' => $n('croe_doc_desc', $d->doc_desc_id), 'originator' => $n('croe_doc_originator', $d->originator_id), 'ref' => $d->doc_ref_no,
                'issue' => $d->issue_no, 'date' => $d->issue_date, 'cr_issue' => $d->rel_cr_issue, 'current' => $d->active && (int) $d->rel_cr_issue === $issue]),
            'soldTo' => $customer($cr->sold_to_id ? Customer::find($cr->sold_to_id) : $wo->customer),
            'billTo' => $customer($cr->bill_to_id ? Customer::find($cr->bill_to_id) : $wo->customer),
            'shipTo' => $shipTo ? ($shipTo->address ? array_merge(array_filter([$shipTo->customer_id ? Customer::whereKey($shipTo->customer_id)->value('company_name') : null]), preg_split('/\r?\n/', trim($shipTo->address))) : $customer($shipTo->customer_id ? Customer::find($shipTo->customer_id) : null)) : [],
            'shipToCode' => $shipTo?->code ?? 'A',
            'notifyParty' => $customer($cr->notify_party_id ? Customer::find($cr->notify_party_id) : null),
        ];
    }

    private function pct($v): string
    {
        return $v === null ? '0' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }
}
