<?php

namespace Modules\Quality\Services;

use App\Support\UnitContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Quality Reports and GRN Status to Suppliers (desktop QualityReports, StatusofGRNtoSuppliers). */
class QualityReportService
{
    /** key => [label, group, filters used, description] */
    public const REPORTS = [
        'qc_status' => ['GRN QC status', 'Quality', ['from', 'to', 'supplier', 'group', 'part'], 'Quantities with a QC decision and the issues found.'],
        'performance' => ['Supplier quality performance', 'Quality', ['from', 'to', 'supplier', 'group'], 'Rating out of 100 per supplier and part group, by GRN QA date.'],
        'performance_detail' => ['Supplier quality detail', 'Quality', ['from', 'to', 'supplier', 'group'], 'What each supplier sent and how it was decided.'],
        'grn_status' => ['GRN status to suppliers', 'Suppliers', ['from', 'to', 'supplier', 'part'], 'Receipt and inspection result of each GRN line, to share with the supplier.'],
    ];

    /** Old GRNQCstatus columns. */
    private const ISSUES = [
        'identifytraceissue' => 'Identification & traceability', 'wrongmaterial' => 'Wrong material supply', 'heattreatmentissue' => 'Heat treatment', 'chemistryissue' => 'Material testing', 'rt_utissue' => 'NDT',
        'weldingissue' => 'Welding', 'processincomplete' => 'Process incomplete', 'crack' => 'Raw material defect', 'visualissue' => 'Visual / surface defect or damage', 'hydroleak' => 'Hydro leak',
        'dimensionalissue' => 'Dimensional', 'nutfoul' => 'Nut foul', 'docnotrecd' => 'Document not received', 'rtfilmnotreceived' => 'RT film not received', 'documentcorrection' => 'Document error',
        'ecoissue' => 'Engineering', 'purchaseissue' => 'Purchase', 'assemblypurpose' => 'Assembly purpose', 'wrongmaterialsent' => 'Wrong material sent', 'handlingdamage' => 'Handling damage',
        'materialnotavailable' => 'Material not available', 'nonmovingparts' => 'Non moving parts', 'wronglyraised' => 'Wrongly raised',
    ];

    /** @return array<string, array<int, mixed>> */
    public function reports(): array
    {
        return self::REPORTS;
    }

    /** @return array<string, string> */
    public function months(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array{columns: array<string, string>, rows: Collection, totals: array<string, float>, money: list<string>}
     */
    public function run(string $report, array $f): array
    {
        return match ($report) {
            'qc_status' => $this->qcStatus($f),
            'performance' => $this->performance($f),
            'performance_detail' => $this->performanceDetail($f),
            'grn_status' => $this->grnStatus($f),
        };
    }

    /** GRN lines of this unit that were inspected, by QA date. */
    private function lines(array $f): Builder
    {
        return DB::table('str_grn_lines as l')->join('str_grns as gr', 'gr.id', '=', 'l.grn_id')->leftJoin('bom_part_numbers as pn', 'pn.part_number', '=', 'l.part_number')
            ->leftJoin('pur_part_code_groups as g', 'g.part_code', '=', 'pn.part_code')->leftJoin('pur_part_groups as pg', 'pg.code', '=', 'g.group_code')
            ->leftJoin('pur_part_sub_groups as sg', fn ($j) => $j->on('sg.code', '=', 'g.sub_group_code')->on('sg.group_code', '=', 'g.group_code'))
            ->where('gr.unit', app(UnitContext::class)->id())->whereNotNull('gr.qa_date')
            ->when(($f['from'] ?? '') !== '', fn ($q) => $q->where('gr.qa_date', '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($q) => $q->where('gr.qa_date', '<=', $f['to']))
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('gr.supplier_id', $f['supplier_id']))->when(($f['group'] ?? '') !== '', fn ($q) => $q->where('g.group_code', $f['group']))
            ->when(($f['part'] ?? '') !== '', fn ($q) => $q->where('l.part_number', 'like', '%'.$f['part'].'%'));
    }

    private function qcStatus(array $f): array
    {
        $rows = $this->lines($f)->join('qc_status_entries as e', fn ($j) => $j->on('e.grn_id', '=', 'l.grn_id')->on('e.line_no', '=', 'l.line_no'))->leftJoin('qc_status_options as o', 'o.id', '=', 'e.option_id')
            ->whereNotIn('gr.po_type', config('fcc_stores.misc_po_types'))->orderBy('gr.qa_date')->orderBy('gr.grn_no')->orderBy('e.sno')
            ->get(['o.name as decision', 'gr.grn_no', 'gr.grn_date', 'gr.qa_date', 'gr.po_no', 'gr.invoice_no', 'gr.supplier_name', 'gr.qa_by_code', 'gr.qa_remarks', 'gr.quarantine_remarks', 'l.part_number', 'l.description', 'pg.description as part_group', 'e.batch_no', 'e.qty', 'e.issues'])
            ->map(fn ($r) => ['decision' => $r->decision, 'grn' => $r->grn_no, 'grn_date' => $this->date($r->grn_date), 'qa_date' => $this->date($r->qa_date), 'po' => $r->po_no, 'invoice' => $r->invoice_no, 'supplier' => $r->supplier_name, 'part' => $r->part_number, 'description' => $r->description, 'group' => $r->part_group, 'batch' => $r->batch_no, 'qty' => (float) $r->qty,
                'issues' => collect(json_decode((string) $r->issues, true) ?: [])->map(fn ($k) => self::ISSUES[$k] ?? $k)->implode(', '), 'remarks' => trim($r->qa_remarks.' '.$r->quarantine_remarks), 'by' => $r->qa_by_code]);

        return $this->result(['decision' => 'QC decision', 'grn' => 'GRN', 'grn_date' => 'GRN date', 'qa_date' => 'QA date', 'po' => 'PO', 'invoice' => 'Invoice', 'supplier' => 'Supplier', 'part' => 'Part number', 'description' => 'Description', 'group' => 'Part group', 'batch' => 'Heat / batch', 'qty' => 'Affected qty', 'issues' => 'Issues', 'remarks' => 'Remarks', 'by' => 'Inspected by'], $rows, ['qty']);
    }

    /** Totals per supplier and part group. */
    private function totals(array $f): Collection
    {
        return $this->lines($f)->join('pur_suppliers as s', 's.id', '=', 'gr.supplier_id')->where('l.qty_received', '>', 0)->groupBy('s.name', 'pg.description')->orderBy('s.name')->orderBy('pg.description')
            ->selectRaw('s.name as supplier_name, pg.description as part_group, SUM(l.qty_received) as received, SUM(l.qty_accepted) as accepted, SUM(l.qty_quarantine_accepted) as quarantine_accepted, SUM(l.qty_conditional) as conditional, SUM(l.qty_rework) as rework, SUM(l.qty_rejected) as rejected, SUM(l.qty_scrap) as scrap, SUM(l.qty_nrdc) as nrdc, SUM(l.qty_quarantine) as quarantine, MAX(CASE WHEN sg.rm_category = 1 THEN 1 ELSE 0 END) as rm')->get();
    }

    /**
     * Desktop fillsupplierperformancelatestcon: direct accepted scores 95 (raw material 80) and quarantine accepted 90% of that, as a share of received,
     * plus 3 for NCRs and 2 for deviations. The desktop adds those 5 to every supplier, because its check always finds a row without one.
     */
    private function performance(array $f): array
    {
        $rows = $this->totals($f)->map(function ($r) {
            $weight = (int) $r->rm > 0 ? 80 : 95;
            $received = (float) $r->received ?: 1;
            $direct = (float) $r->accepted; // the line keeps quarantine accepted and conditional apart
            $score = $direct * $weight / $received + (float) $r->quarantine_accepted * 0.9 * $weight / $received;

            return ['supplier' => $r->supplier_name, 'group' => $r->part_group, 'received' => (float) $r->received, 'direct' => round($direct, 3), 'quarantine_accepted' => (float) $r->quarantine_accepted, 'rating' => round($score + 5, 2)];
        });

        return $this->result(['supplier' => 'Supplier', 'group' => 'Part group', 'received' => 'Received', 'direct' => 'Direct accepted', 'quarantine_accepted' => 'Quarantine accepted', 'rating' => 'Quality performance'], $rows, ['received', 'direct', 'quarantine_accepted']);
    }

    private function performanceDetail(array $f): array
    {
        $rows = $this->totals($f)->map(fn ($r) => ['supplier' => $r->supplier_name, 'group' => $r->part_group, 'received' => (float) $r->received, 'accepted' => (float) $r->accepted + (float) $r->conditional + (float) $r->quarantine_accepted, 'direct' => (float) $r->accepted, 'conditional' => (float) $r->conditional, 'quarantine_accepted' => (float) $r->quarantine_accepted, 'quarantine' => (float) $r->quarantine, 'rework' => (float) $r->rework, 'rejected' => (float) $r->rejected, 'scrap' => (float) $r->scrap, 'nrdc' => (float) $r->nrdc]);

        return $this->result(['supplier' => 'Supplier', 'group' => 'Part group', 'received' => 'Received', 'accepted' => 'Accepted', 'direct' => 'Direct accepted', 'conditional' => 'Conditional', 'quarantine_accepted' => 'Quarantine accepted', 'quarantine' => 'In quarantine', 'rework' => 'Rework', 'rejected' => 'Rejected', 'scrap' => 'Scrap', 'nrdc' => 'NRDC'], $rows, ['received', 'accepted', 'direct', 'conditional', 'quarantine_accepted', 'quarantine', 'rework', 'rejected', 'scrap', 'nrdc']);
    }

    private function grnStatus(array $f): array
    {
        $rows = $this->lines($f)->orderBy('gr.supplier_name')->orderBy('gr.grn_date')->orderBy('l.line_no')
            ->get(['gr.po_no', 'gr.po_date', 'gr.grn_no', 'gr.grn_date', 'gr.invoice_no', 'gr.invoice_date', 'gr.supplier_name', 'l.part_number', 'l.description', 'l.qty_received', 'l.qty_accepted', 'l.qty_quarantine_accepted', 'l.qty_conditional', 'l.qty_rework', 'l.qty_rejected', 'l.qty_scrap', 'l.qty_quarantine'])
            ->map(fn ($r) => ['supplier' => $r->supplier_name, 'po' => $r->po_no, 'po_date' => $this->date($r->po_date), 'grn' => $r->grn_no, 'grn_date' => $this->date($r->grn_date), 'invoice' => $r->invoice_no, 'invoice_date' => $this->date($r->invoice_date), 'part' => $r->part_number, 'description' => $r->description, 'received' => (float) $r->qty_received, 'accepted' => (float) $r->qty_accepted + (float) $r->qty_quarantine_accepted + (float) $r->qty_conditional, 'rework' => (float) $r->qty_rework, 'rejected' => (float) $r->qty_rejected + (float) $r->qty_scrap, 'quarantine' => (float) $r->qty_quarantine]);

        return $this->result(['supplier' => 'Supplier', 'po' => 'PO', 'po_date' => 'PO date', 'grn' => 'GRN', 'grn_date' => 'GRN date', 'invoice' => 'Invoice', 'invoice_date' => 'Invoice date', 'part' => 'Part number', 'description' => 'Description', 'received' => 'Received', 'accepted' => 'Accepted', 'rework' => 'Rework', 'rejected' => 'Rejected', 'quarantine' => 'Quarantine'], $rows, ['received', 'accepted', 'rework', 'rejected', 'quarantine']);
    }

    private function result(array $columns, Collection $rows, array $sum): array
    {
        $totals = [];
        foreach ($sum as $col) {
            $totals[$col] = round($rows->sum(fn ($r) => (float) ($r[$col] ?? 0)), 2);
        }

        return ['columns' => $columns, 'rows' => $rows->values(), 'totals' => $totals, 'money' => []];
    }

    private function date(?string $value): string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y') : '';
    }
}
