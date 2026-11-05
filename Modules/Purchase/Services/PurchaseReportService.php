<?php

namespace Modules\Purchase\Services;

use App\Support\UnitContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\LookupService;

/**
 * Purchase reports (desktop "Purchase Reports", "Expediting Report", "Other Reports", "Trend Analysis"):
 * the ones that work on the data in the web ERP. Each returns columns, rows and totals.
 */
class PurchaseReportService
{
    /** key => [label, group, filters used, description] */
    public const REPORTS = [
        'datewise' => ['Datewise PO report', 'Purchase', ['dates', 'supplier', 'type', 'group', 'part', 'po', 'originator', 'flags'], 'Every PO line placed in the period.'],
        'pending' => ['Pending order report (detailed)', 'Expediting', ['supplier', 'type', 'group', 'part', 'po'], 'Open approved PO lines not yet fully received, with lateness.'],
        'pending_supplier' => ['Pending order report (consolidated)', 'Expediting', ['supplier', 'type', 'group'], 'Pending lines and value per supplier.'],
        'oa_pending' => ['OA pending report', 'Expediting', ['supplier', 'type', 'group', 'po'], 'Approved PO lines without a supplier order acknowledgement.'],
        'amendments' => ['Amendment analysis', 'Purchase', ['dates', 'supplier', 'po'], 'PO amendments with reason, what changed and the value difference.'],
        'suppliers' => ['Supplier master', 'Suppliers', ['supplier', 'dates'], 'Suppliers with contacts, part groups and PO value in the period.'],
        'approved_suppliers' => ['Approved supplier list', 'Suppliers', ['supplier', 'group', 'critical', 'method'], 'Approved scope of each supplier from the supplier evaluations.'],
        'evaluations_due' => ['Supplier re-evaluation due', 'Suppliers', ['supplier', 'dates'], 'Next assessment dates of the suppliers.'],
        'lead_times' => ['Lead time', 'Purchase', ['part', 'group'], 'Lead days and EOQ of the parts, with supplier quoted lead times and prices.'],
        'trend' => ['Trend analysis (by month)', 'Analysis', ['dates', 'supplier', 'type'], 'Number and value of POs placed each month.'],
        'supplier_value' => ['Purchase value by supplier', 'Analysis', ['dates', 'type', 'group'], 'PO value and lines per supplier in the period.'],
        'advances' => ['Advance payment report', 'Purchase', ['dates', 'supplier', 'po'], 'Advance requests with approvals and amounts paid.'],
    ];

    public function __construct(private LookupService $lookups) {}

    /**
     * @param  array<string, mixed>  $f  filters: from, to, supplier_id, po_type, group, part, po, originator, flag, critical, method
     * @return array{columns: array<string, string>, rows: Collection, totals: array<string, float>, money: list<string>}
     */
    public function run(string $report, array $f): array
    {
        return match ($report) {
            'datewise' => $this->datewise($f),
            'pending' => $this->pending($f),
            'pending_supplier' => $this->pendingBySupplier($f),
            'oa_pending' => $this->oaPending($f),
            'amendments' => $this->amendments($f),
            'suppliers' => $this->suppliers($f),
            'approved_suppliers' => $this->approvedSuppliers($f),
            'evaluations_due' => $this->evaluationsDue($f),
            'lead_times' => $this->leadTimes($f),
            'trend' => $this->trend($f),
            'supplier_value' => $this->supplierValue($f),
            'advances' => $this->advances($f),
        };
    }

    /** PO lines of this unit with supplier and part group, filtered. */
    private function lines(array $f, bool $dates = true): Builder
    {
        return DB::table('pur_order_lines as l')
            ->join('pur_orders as o', 'o.id', '=', 'l.order_id')
            ->join('pur_suppliers as s', 's.id', '=', 'o.supplier_id')
            ->leftJoin('bom_part_numbers as pn', 'pn.part_number', '=', 'l.part_number')
            ->leftJoin('pur_part_code_groups as g', 'g.part_code', '=', 'pn.part_code')
            ->leftJoin('pur_part_groups as pg', 'pg.code', '=', 'g.group_code')
            ->where('o.unit', app(UnitContext::class)->id())
            ->when($dates && ($f['from'] ?? '') !== '', fn ($q) => $q->where('o.po_date', '>=', $f['from']))
            ->when($dates && ($f['to'] ?? '') !== '', fn ($q) => $q->where('o.po_date', '<=', $f['to']))
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('o.supplier_id', $f['supplier_id']))
            ->when(($f['po_type'] ?? '') !== '', fn ($q) => $q->where('o.po_type', (int) $f['po_type']))
            ->when(($f['group'] ?? '') !== '', fn ($q) => $q->where('g.group_code', $f['group']))
            ->when(($f['part'] ?? '') !== '', fn ($q) => $q->where('l.part_number', 'like', '%'.$f['part'].'%'))
            ->when(($f['po'] ?? '') !== '', fn ($q) => $q->where('o.po_no', 'like', '%'.$f['po'].'%'))
            ->when(($f['originator'] ?? '') !== '', fn ($q) => $q->where('o.created_by_code', $f['originator']))
            ->when(($f['flag'] ?? '') !== '', fn ($q) => $q->where('o.'.$f['flag'], true));
    }

    private function datewise(array $f): array
    {
        $types = config('fcc_purchase.po_types');
        $rows = $this->lines($f)->orderBy('o.po_date')->orderBy('o.po_no')->orderBy('l.line_no')
            ->get(['o.po_no', 'o.po_date', 'o.po_type', 'o.status', 'o.approval_status', 'o.created_by_code', 'o.quote_ref', 'o.currency_id', 's.code', 's.name',
                'l.line_no', 'l.part_number', 'l.description', 'l.qty', 'l.unit_value', 'l.total_value', 'l.due_date', 'l.received_qty', 'pg.description as part_group'])
            ->map(fn ($r) => ['po_no' => $r->po_no, 'po_date' => $this->date($r->po_date), 'po_type' => $types[$r->po_type][0] ?? $r->po_type,
                'supplier' => "{$r->code} - {$r->name}", 'part_group' => $r->part_group, 'line' => $r->line_no, 'part_number' => $r->part_number, 'description' => $r->description,
                'qty' => (float) $r->qty, 'currency' => $this->currency($r->currency_id), 'unit_value' => (float) $r->unit_value, 'value' => (float) $r->total_value,
                'due_date' => $this->date($r->due_date), 'received' => (float) $r->received_qty, 'status' => $this->status($r->status, $r->approval_status),
                'originator' => $r->created_by_code, 'quote_ref' => $r->quote_ref]);

        return $this->result(['po_no' => 'PO Number', 'po_date' => 'PO Date', 'po_type' => 'PO Type', 'supplier' => 'Supplier', 'part_group' => 'Part Group', 'line' => 'PO Sl. No.',
            'part_number' => 'Part Number', 'description' => 'Part Description', 'qty' => 'PO Quantity', 'currency' => 'Currency', 'unit_value' => 'Unit Value', 'value' => 'Value',
            'due_date' => 'PO Due Date', 'received' => 'Received Quantity', 'status' => 'PO Status', 'originator' => 'PO Originator', 'quote_ref' => 'Quote Ref'],
            $rows, ['qty', 'value', 'received'], ['unit_value', 'value']);
    }

    /** Open, approved PO lines with a balance (desktop Pendingorderreport "Order Pending Report", detailed). */
    private function pendingQuery(array $f): Builder
    {
        return $this->lines($f, false)->where('o.status', 'open')->whereIn('o.approval_status', ['approved', 'sent'])->whereColumn('l.received_qty', '<', 'l.qty');
    }

    private function pending(array $f): array
    {
        $today = Carbon::today();
        $rows = $this->pendingQuery($f)->orderByRaw('COALESCE(l.supplier_date, l.due_date)')
            ->get(['o.po_no', 'o.po_date', 'o.currency_id', 's.code', 's.name', 'l.line_no', 'l.part_number', 'l.description', 'l.qty', 'l.received_qty', 'l.unit_value',
                'l.due_date', 'l.supplier_date', 'l.oa_no', 'l.supplier_status', 'l.delay_reason', 'l.critical', 'pg.description as part_group'])
            ->map(function ($r) use ($today) {
                $pending = (float) $r->qty - (float) $r->received_qty;
                $expected = Carbon::parse($r->supplier_date ?? $r->due_date);

                return ['po_no' => $r->po_no, 'po_date' => $this->date($r->po_date), 'supplier' => "{$r->code} - {$r->name}", 'part_group' => $r->part_group, 'line' => $r->line_no,
                    'part_number' => $r->part_number, 'description' => $r->description, 'qty' => (float) $r->qty, 'received' => (float) $r->received_qty, 'pending' => $pending,
                    'pending_value' => round($pending * (float) $r->unit_value, 2), 'currency' => $this->currency($r->currency_id), 'due_date' => $this->date($r->due_date),
                    'supplier_date' => $this->date($r->supplier_date), 'days_late' => $expected->lt($today) ? (int) $expected->diffInDays($today) : 0,
                    'oa_no' => $r->oa_no, 'material_status' => $r->supplier_status, 'delay_reason' => $r->delay_reason, 'critical' => $r->critical ? 'Yes' : ''];
            });

        return $this->result(['po_no' => 'PO Number', 'po_date' => 'PO Date', 'supplier' => 'Supplier', 'part_group' => 'Part Group', 'line' => 'PO Sl. No.',
            'part_number' => 'Part Number', 'description' => 'Part Description', 'qty' => 'PO Quantity', 'received' => 'Received Quantity', 'pending' => 'PO Balance Quantity',
            'pending_value' => 'Balance Value', 'currency' => 'Currency', 'due_date' => 'PO Due Date', 'supplier_date' => 'Supplier Delivery Date', 'days_late' => 'Days Late',
            'oa_no' => 'OA Number', 'material_status' => 'Material Status', 'delay_reason' => 'Reason For Delay', 'critical' => 'Critical'],
            $rows, ['pending', 'pending_value'], ['pending_value']);
    }

    private function pendingBySupplier(array $f): array
    {
        $today = Carbon::today()->toDateString();
        $rows = $this->pendingQuery($f)->groupBy('s.id', 's.code', 's.name')->orderBy('s.name')
            ->selectRaw('s.code, s.name, COUNT(DISTINCT o.id) as pos, COUNT(*) as line_count, SUM((l.qty - l.received_qty) * l.unit_value) as value,'
                .' SUM(CASE WHEN COALESCE(l.supplier_date, l.due_date) < ? THEN 1 ELSE 0 END) as overdue, SUM(CASE WHEN l.oa_no IS NULL THEN 1 ELSE 0 END) as oa_pending', [$today])
            ->get()->map(fn ($r) => ['supplier' => "{$r->code} - {$r->name}", 'pos' => (int) $r->pos, 'lines' => (int) $r->line_count, 'value' => round((float) $r->value, 2),
                'overdue' => (int) $r->overdue, 'oa_pending' => (int) $r->oa_pending]);

        return $this->result(['supplier' => 'Supplier', 'pos' => 'Open POs', 'lines' => 'Pending Lines', 'value' => 'Pending Value', 'overdue' => 'Lines Past Delivery Date',
            'oa_pending' => 'OA Pending'], $rows, ['pos', 'lines', 'value', 'overdue', 'oa_pending'], ['value']);
    }

    private function oaPending(array $f): array
    {
        $today = Carbon::today();
        $rows = $this->pendingQuery($f)->whereNull('l.oa_no')->orderBy('o.po_date')
            ->get(['o.po_no', 'o.po_date', 'o.sent_at', 'o.approved_at', 's.code', 's.name', 's.phone', 'l.line_no', 'l.part_number', 'l.description', 'l.qty', 'l.due_date'])
            ->map(fn ($r) => ['po_no' => $r->po_no, 'po_date' => $this->date($r->po_date), 'supplier' => "{$r->code} - {$r->name}", 'phone' => $r->phone, 'line' => $r->line_no,
                'part_number' => $r->part_number, 'description' => $r->description, 'qty' => (float) $r->qty, 'due_date' => $this->date($r->due_date),
                'days' => (int) Carbon::parse($r->sent_at ?? $r->approved_at ?? $r->po_date)->startOfDay()->diffInDays($today)]);

        return $this->result(['po_no' => 'PO Number', 'po_date' => 'PO Date', 'supplier' => 'Supplier', 'phone' => 'Phone-1', 'line' => 'PO Sl. No.', 'part_number' => 'Part Number',
            'description' => 'Part Description', 'qty' => 'PO Quantity', 'due_date' => 'PO Due Date', 'days' => 'No Days from PO Date'], $rows, ['qty'], []);
    }

    private function amendments(array $f): array
    {
        $reasons = DB::table('pur_amend_reasons')->pluck('description', 'code');
        $orders = DB::table('pur_orders as o')->join('pur_suppliers as s', 's.id', '=', 'o.supplier_id')->where('o.unit', app(UnitContext::class)->id())->where('o.amendment_no', '>', 0)
            ->when(($f['from'] ?? '') !== '', fn ($q) => $q->where('o.po_date', '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($q) => $q->where('o.po_date', '<=', $f['to']))
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('o.supplier_id', $f['supplier_id']))->when(($f['po'] ?? '') !== '', fn ($q) => $q->where('o.po_no', 'like', '%'.$f['po'].'%'))
            ->orderBy('o.base_no')->orderBy('o.amendment_no')->get(['o.po_no', 'o.base_no', 'o.amendment_no', 'o.po_date', 'o.total_value', 'o.amend_reason', 'o.amend_reason_code', 'o.amend_flags', 's.code', 's.name']);
        $previous = DB::table('pur_orders')->whereIn('base_no', $orders->pluck('base_no')->unique())->get(['base_no', 'amendment_no', 'total_value'])
            ->mapWithKeys(fn ($o) => [$o->base_no.'|'.$o->amendment_no => (float) $o->total_value]);
        $rows = $orders->map(fn ($r) => ['po_no' => $r->po_no, 'po_date' => $this->date($r->po_date), 'month' => Carbon::parse($r->po_date)->format('M Y'), 'supplier' => "{$r->code} - {$r->name}",
            'reason' => $reasons[$r->amend_reason_code] ?? '', 'changed' => implode(', ', array_map(fn ($x) => str_replace('_', ' ', $x), json_decode((string) $r->amend_flags, true) ?: [])),
            'remarks' => $r->amend_reason, 'value' => (float) $r->total_value,
            'difference' => isset($previous[$r->base_no.'|'.($r->amendment_no - 1)]) ? round((float) $r->total_value - $previous[$r->base_no.'|'.($r->amendment_no - 1)], 2) : null]);

        return $this->result(['po_no' => 'Amendment', 'po_date' => 'PO Date', 'month' => 'Amendment Month', 'supplier' => 'Supplier', 'reason' => 'Amend Reason', 'changed' => 'Changed',
            'remarks' => 'Remarks', 'value' => 'PO Value', 'difference' => 'Value Difference'], $rows, ['difference'], ['value', 'difference']);
    }

    private function suppliers(array $f): array
    {
        $value = DB::table('pur_orders')->where('unit', app(UnitContext::class)->id())->whereIn('status', ['open', 'closed'])
            ->when(($f['from'] ?? '') !== '', fn ($q) => $q->where('po_date', '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($q) => $q->where('po_date', '<=', $f['to']))
            ->selectRaw('supplier_id, COUNT(*) as pos, SUM(total_value) as value')->groupBy('supplier_id');
        $rows = DB::table('pur_suppliers as s')->leftJoinSub($value, 'v', 'v.supplier_id', '=', 's.id')
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('s.id', $f['supplier_id']))
            ->selectSub(DB::table('pur_supplier_contacts')->selectRaw('MIN(name)')->whereColumn('supplier_id', 's.id'), 'contact')
            ->selectSub(DB::table('pur_supplier_groups')->selectRaw('COUNT(*)')->whereColumn('supplier_id', 's.id'), 'groups')
            ->addSelect('s.*', 'v.pos', 'v.value')->orderBy('s.name')->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'city' => $r->city, 'state' => $r->state, 'phone' => $r->phone, 'email' => $r->email, 'contact' => $r->contact,
                'gst' => $r->gst_no, 'class' => config('fcc_purchase.supplier_classes')[$r->classification] ?? $r->classification,
                'status' => $r->is_inactive ? 'Inactive' : (config('fcc_purchase.supplier_statuses')[$r->status] ?? $r->status), 'approved' => $r->is_approved ? 'Yes' : '',
                'mov' => $r->min_order_value !== null ? (float) $r->min_order_value : null, 'groups' => (int) $r->groups, 'last_audit' => $this->date($r->last_audit_date),
                'pos' => (int) $r->pos, 'value' => (float) $r->value]);

        return $this->result(['code' => 'Supplier Code', 'name' => 'Supplier Name', 'city' => 'City', 'state' => 'State', 'phone' => 'Phone-1', 'email' => 'Email', 'contact' => 'Contact',
            'gst' => 'GST No', 'class' => 'Class', 'status' => 'Status', 'approved' => 'Approved', 'mov' => 'Min. Order Value', 'groups' => 'Part Groups', 'last_audit' => 'Last Audit',
            'pos' => 'POs (period)', 'value' => 'PO Value (period)'], $rows, ['pos', 'value'], ['mov', 'value']);
    }

    /** Desktop OtherReports "Approved Supplier List": approved scope lines of the evaluations. */
    private function approvedSuppliers(array $f): array
    {
        $types = config('fcc_purchase_masters.assessment_types');
        $methods = DB::table('pur_assessment_methods')->pluck('description', 'code');
        $rows = DB::table('pur_evaluation_scopes as sc')->join('pur_evaluations as e', 'e.id', '=', 'sc.evaluation_id')->join('pur_suppliers as s', 's.id', '=', 'e.supplier_id')
            ->leftJoin('pur_part_groups as pg', 'pg.code', '=', 'sc.group_code')
            ->leftJoin('pur_part_sub_groups as psg', fn ($j) => $j->on('psg.group_code', '=', 'sc.group_code')->on('psg.code', '=', 'sc.sub_group_code'))
            ->where('sc.status', 1)
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('e.supplier_id', $f['supplier_id']))
            ->when(($f['group'] ?? '') !== '', fn ($q) => $q->where('sc.group_code', $f['group']))
            ->when(($f['critical'] ?? '') !== '', fn ($q) => $q->where('e.critical', $f['critical'] === '1'))
            ->when(($f['method'] ?? '') !== '', fn ($q) => $q->where('e.method', $f['method']))
            ->orderBy('s.name')->orderBy('sc.group_code')->orderBy('sc.sub_group_code')
            ->get(['s.code', 's.name', 'pg.description as grp', 'psg.description as sub', 'e.number', 'e.assessment_type', 'e.method', 'e.status_date', 'e.next_date', 'e.critical'])
            ->map(fn ($r) => ['supplier' => "{$r->code} - {$r->name}", 'group' => $r->grp, 'sub' => $r->sub, 'assessment' => $r->number, 'type' => $types[$r->assessment_type] ?? $r->assessment_type,
                'method' => $methods[$r->method] ?? '', 'approved_on' => $this->date($r->status_date), 'next' => $this->date($r->next_date), 'critical' => $r->critical ? 'Yes' : '']);

        return $this->result(['supplier' => 'Supplier Name', 'group' => 'Part Group', 'sub' => 'Part Sub Group', 'assessment' => 'Assessment No', 'type' => 'Assessment Type',
            'method' => 'Latest Evaluation Method', 'approved_on' => 'Latest Evaluation Date', 'next' => 'Next assesment Date', 'critical' => 'Criticality'], $rows, [], []);
    }

    private function evaluationsDue(array $f): array
    {
        $methods = DB::table('pur_assessment_methods')->pluck('description', 'code');
        $latest = DB::table('pur_evaluations')->selectRaw('supplier_id, MAX(id) as id')->groupBy('supplier_id');
        $rows = DB::table('pur_evaluations as e')->joinSub($latest, 'm', 'm.id', '=', 'e.id')->join('pur_suppliers as s', 's.id', '=', 'e.supplier_id')
            ->whereNotNull('e.next_date')
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('e.supplier_id', $f['supplier_id']))
            ->when(($f['from'] ?? '') !== '', fn ($q) => $q->where('e.next_date', '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($q) => $q->where('e.next_date', '<=', $f['to']))
            ->orderBy('e.next_date')->get(['s.code', 's.name', 'e.number', 'e.status_date', 'e.method', 'e.next_date', 'e.critical'])
            ->map(fn ($r) => ['supplier' => "{$r->code} - {$r->name}", 'assessment' => $r->number, 'last' => $this->date($r->status_date), 'method' => $methods[$r->method] ?? '',
                'next' => $this->date($r->next_date), 'overdue' => Carbon::parse($r->next_date)->isPast() ? 'Overdue' : '', 'critical' => $r->critical ? 'Yes' : '']);

        return $this->result(['supplier' => 'Supplier Name', 'assessment' => 'Assessment No', 'last' => 'Last Evaluation Date', 'method' => 'Last Method', 'next' => 'Next assesment Date',
            'overdue' => 'Status', 'critical' => 'Criticality'], $rows, [], []);
    }

    private function leadTimes(array $f): array
    {
        $quoted = DB::table('pur_supplier_prices')->selectRaw('part_number, MIN(lead_time_days) as min_lead, MAX(lead_time_days) as max_lead, MIN(unit_price) as min_price, COUNT(*) as suppliers')->groupBy('part_number');
        $rows = DB::table('pur_lead_times as t')->leftJoin('bom_part_numbers as pn', 'pn.part_number', '=', 't.part_number')
            ->leftJoin('pur_part_code_groups as g', 'g.part_code', '=', 'pn.part_code')->leftJoin('pur_part_groups as pg', 'pg.code', '=', 'g.group_code')
            ->leftJoinSub($quoted, 'q', 'q.part_number', '=', 't.part_number')
            ->when(($f['part'] ?? '') !== '', fn ($q) => $q->where('t.part_number', 'like', '%'.$f['part'].'%'))
            ->when(($f['group'] ?? '') !== '', fn ($q) => $q->where('g.group_code', $f['group']))
            ->orderBy('t.part_number')->get(['t.*', 'pn.description', 'pg.description as grp', 'q.min_lead', 'q.max_lead', 'q.min_price', 'q.suppliers'])
            ->map(fn ($r) => ['part_number' => $r->part_number, 'description' => $r->description, 'group' => $r->grp, 'lead' => $r->lead_days, 'user_lead' => $r->user_lead_days,
                'calc_lead' => $r->calc_lead_days, 'eoq' => $r->eoq, 'suppliers' => (int) $r->suppliers, 'quoted_lead' => $r->min_lead === null ? '' : ($r->min_lead == $r->max_lead ? $r->min_lead : "{$r->min_lead} - {$r->max_lead}"),
                'min_price' => $r->min_price !== null ? (float) $r->min_price : null]);

        return $this->result(['part_number' => 'Part Number', 'description' => 'Part Description', 'group' => 'Part Group', 'lead' => 'Lead Days', 'user_lead' => 'User Lead Days',
            'calc_lead' => 'Calc. Lead Days', 'eoq' => 'EOQ', 'suppliers' => 'Suppliers Priced', 'quoted_lead' => 'Agreed Lead Days', 'min_price' => 'Lowest Price'], $rows, [], ['min_price']);
    }

    /** Desktop trendananlysis: POs placed per month. */
    private function trend(array $f): array
    {
        $rows = DB::table('pur_orders as o')->where('o.unit', app(UnitContext::class)->id())->whereIn('o.status', ['open', 'closed'])
            ->when(($f['from'] ?? '') !== '', fn ($q) => $q->where('o.po_date', '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($q) => $q->where('o.po_date', '<=', $f['to']))
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('o.supplier_id', $f['supplier_id']))->when(($f['po_type'] ?? '') !== '', fn ($q) => $q->where('o.po_type', (int) $f['po_type']))
            ->get(['o.po_date', 'o.total_value', 'o.supplier_id', 'o.status', 'o.amendment_no'])
            ->groupBy(fn ($o) => Carbon::parse($o->po_date)->format('Y-m'))->sortKeys()
            ->map(fn ($g, $month) => ['month' => Carbon::parse($month.'-01')->format('M Y'), 'pos' => $g->count(), 'amendments' => $g->where('amendment_no', '>', 0)->count(),
                'suppliers' => $g->pluck('supplier_id')->unique()->count(), 'value' => round($g->sum(fn ($o) => (float) $o->total_value), 2),
                'closed' => $g->where('status', 'closed')->count()])->values();

        return $this->result(['month' => 'Month', 'pos' => 'POs', 'amendments' => 'Amendments', 'suppliers' => 'Suppliers', 'value' => 'PO Value', 'closed' => 'Fully Received'],
            $rows, ['pos', 'amendments', 'value', 'closed'], ['value']);
    }

    private function supplierValue(array $f): array
    {
        $rows = $this->lines($f)->whereIn('o.status', ['open', 'closed'])->groupBy('s.id', 's.code', 's.name')
            ->selectRaw('s.code, s.name, COUNT(DISTINCT o.id) as pos, COUNT(*) as line_count, SUM(l.total_value) as value, SUM(l.received_qty * l.unit_value) as received')
            ->orderByDesc('value')->get()
            ->map(fn ($r) => ['supplier' => "{$r->code} - {$r->name}", 'pos' => (int) $r->pos, 'lines' => (int) $r->line_count, 'value' => round((float) $r->value, 2), 'received' => round((float) $r->received, 2)]);
        $total = max(0.01, $rows->sum('value'));
        $rows = $rows->map(fn ($r) => $r + ['share' => round($r['value'] / $total * 100, 1)]);

        return $this->result(['supplier' => 'Supplier', 'pos' => 'POs', 'lines' => 'Lines', 'value' => 'PO Value', 'received' => 'Value of parts received', 'share' => 'Share %'],
            $rows, ['pos', 'lines', 'value', 'received'], ['value', 'received']);
    }

    private function advances(array $f): array
    {
        $paid = DB::table('pur_advance_payments')->selectRaw('request_id, SUM(amount) as paid, MAX(payment_date) as last_paid')->groupBy('request_id');
        $rows = DB::table('pur_advance_requests as a')->leftJoin('pur_orders as o', 'o.po_no', '=', 'a.po_no')->leftJoin('pur_suppliers as s', 's.id', '=', 'o.supplier_id')
            ->leftJoinSub($paid, 'p', 'p.request_id', '=', 'a.id')->where('a.unit', app(UnitContext::class)->id())
            ->when(($f['from'] ?? '') !== '', fn ($q) => $q->where('a.request_date', '>=', $f['from']))->when(($f['to'] ?? '') !== '', fn ($q) => $q->where('a.request_date', '<=', $f['to']))
            ->when(($f['supplier_id'] ?? '') !== '', fn ($q) => $q->where('o.supplier_id', $f['supplier_id']))->when(($f['po'] ?? '') !== '', fn ($q) => $q->where('a.po_no', 'like', '%'.$f['po'].'%'))
            ->orderBy('a.request_date')->get(['a.*', 's.code', 's.name', 'p.paid', 'p.last_paid'])
            ->map(fn ($r) => ['number' => $r->number, 'date' => $this->date($r->request_date), 'po_no' => $r->po_no, 'supplier' => $r->code ? "{$r->code} - {$r->name}" : '',
                'advance' => (float) $r->advance_amount, 'hod' => [null => 'Pending', 1 => 'Approved', 2 => 'Rejected'][$r->hod_status] ?? '',
                'accounts' => [null => 'Pending', 1 => 'Approved', 2 => 'Rejected'][$r->accounts_status] ?? '', 'paid' => (float) $r->paid,
                'balance' => round((float) $r->advance_amount - (float) $r->paid, 2), 'last_paid' => $this->date($r->last_paid), 'requested_by' => $r->requested_by]);

        return $this->result(['number' => 'Advance Request No', 'date' => 'Requested on', 'po_no' => 'PO Number', 'supplier' => 'Supplier', 'advance' => 'Advance Requested',
            'hod' => 'Function Head', 'accounts' => 'Accounts Head', 'paid' => 'Paid', 'balance' => 'Balance', 'last_paid' => 'Last Payment', 'requested_by' => 'Requested by'],
            $rows, ['advance', 'paid', 'balance'], ['advance', 'paid', 'balance']);
    }

    /** @return array{columns: array<string, string>, rows: Collection, totals: array<string, float>, money: list<string>} */
    private function result(array $columns, Collection $rows, array $sum, array $money): array
    {
        $totals = [];
        foreach ($sum as $col) {
            $totals[$col] = round($rows->sum(fn ($r) => (float) ($r[$col] ?? 0)), 2);
        }

        return ['columns' => $columns, 'rows' => $rows->values(), 'totals' => $totals, 'money' => $money];
    }

    private function date(?string $value): string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y') : '';
    }

    private function currency(?int $id): string
    {
        return $this->lookups->metaField('currency', 'code')[$id] ?? '';
    }

    private function status(string $status, string $approval): string
    {
        return $status !== 'open' ? ucfirst($status) : ['requested' => 'Awaiting approval', 'approved' => 'Approved', 'sent' => 'Sent to supplier'][$approval] ?? $approval;
    }
}
