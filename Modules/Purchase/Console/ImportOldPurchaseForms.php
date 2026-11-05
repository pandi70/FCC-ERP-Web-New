<?php

namespace Modules\Purchase\Console;

use Illuminate\Support\Facades\DB;
use Modules\Core\Services\LookupService;

/**
 * Loads the data of the other desktop Purchase forms from CSV exports (old column names in row 1):
 * masters (Part_Group_category, Part_Sub_Group_category, GRNNatureofpurchase, Pur_AmendReasonMaster,
 * Pur_Master_FailReason, Pur_SupAssesmentmaster, Pur_Master_Assesmentagenda, Miscelleneous_Activity),
 * Vendorgroupmaster, PartMaster groups, Rescastpartmap, Pur_supeval / Pur_Supevalscope / Pur_Supevalpoints,
 * LeadTime, Pur_SupOAAck, POsupplierstatus, POPartDetails supplier dates, Pur_Expcriticalpo,
 * Pur_Advrequest / Pur_Advrequestaddpayment, Pur_POAmendHistory. Run after purchase:import-old.
 */
class ImportOldPurchaseForms extends ImportOldPurchase
{
    protected $signature = 'purchase:import-old-forms {folder}';

    protected $description = 'Import the old purchase masters, evaluations, lead times, expediting, advances and amendment history';

    /** GRNNatureofpurchase flag column => PO kind. */
    private const KINDS = ['inventory_po' => 'inventory', 'subcontract_po' => 'subcontract', 'import_po' => 'import', 'miscelleneous_po' => 'miscellaneous',
        'merchant_po' => 'merchant', 'subcontract_po_shoporder' => 'subcontract_shoporder', 'csp_po' => 'csp', 'subcontract_pospecial' => 'subcontract_special',
        'miscellaneous_po_foreign_currency' => 'miscellaneous_foreign', 'subcontract_po_import' => 'subcontract_import', 'voucher' => 'voucher', 'journal' => 'journal'];

    public function handle(LookupService $lookups): int
    {
        $dir = rtrim($this->argument('folder'), '\\/');
        $now = now()->toDateTimeString();
        $stamp = ['created_at' => $now, 'updated_at' => $now];
        $upsert = fn (string $table, array $rows, array $keys) => array_map(fn ($chunk) => DB::table($table)->upsert($chunk, $keys, array_diff(array_keys($chunk[0]), array_merge($keys, ['created_at']))),
            array_chunk(array_values($rows), 500));
        $report = [];

        // ---- Masters
        $rows = [];
        foreach ($this->rows("{$dir}/Part_Group_category.csv") as $r) {
            $rows[] = ['code' => trim($r['code']), 'description' => $this->s($r['description'] ?? null, 70) ?? '-', 'part_category' => $this->s($r['part_category'] ?? null, 4),
                'plan_category' => $this->s($r['plancategory'] ?? null, 20), 'critical_part' => $this->b($r['criticalpart'] ?? null),
                'outsourced' => $this->b($r['outsourcedactivity_process'] ?? null)] + $stamp;
        }
        $upsert('pur_part_groups', $rows, ['code']);
        $report['Part groups'] = count($rows);

        $rows = [];
        foreach ($this->rows("{$dir}/Part_Sub_Group_category.csv") as $r) {
            $rows[trim($r['part_group_code']).'|'.trim($r['code'])] = ['group_code' => trim($r['part_group_code']), 'code' => trim($r['code']),
                'description' => $this->s($r['description'] ?? null, 70) ?? '-', 'criticality' => $this->b($r['criticality'] ?? null), 'rm_category' => $this->b($r['rm_category'] ?? null)] + $stamp;
        }
        $upsert('pur_part_sub_groups', $rows, ['group_code', 'code']);
        $report['Part sub groups'] = count($rows);

        $rows = [];
        foreach ($this->rows("{$dir}/GRNNatureofpurchase.csv") as $r) {
            $kinds = array_values(array_filter(self::KINDS, fn ($k, $col) => $this->b($r[$col] ?? null), ARRAY_FILTER_USE_BOTH));
            $rows[trim($r['grnnatureofpurchasecode'])] = ['code' => trim($r['grnnatureofpurchasecode']), 'description' => $this->s($r['grnbillpassnatureofpurchase'] ?? null, 40) ?? '-',
                'capital' => $this->b($r['capital_revenue'] ?? null), 'po_kinds' => json_encode($kinds), 'tds_pct' => $this->i($r['tdspercentage'] ?? null),
                'asset_expenses' => $this->s($r['asset_expenses'] ?? null, 35), 'heading' => $this->s($r['heading'] ?? null, 35), 'subheading' => $this->s($r['subheading'] ?? null, 35),
                'order_by' => $this->i($r['assetorderby'] ?? null)] + $stamp;
        }
        $upsert('pur_natures', $rows, ['code']);
        $report['Natures of purchase'] = count($rows);

        foreach ([['Pur_AmendReasonMaster', 'pur_amend_reasons', 'code', 'description', 'status'], ['Pur_Master_FailReason', 'pur_fail_reasons', 'code', 'description', null],
            ['Pur_Master_Assesmentagenda', 'pur_assessment_agendas', 'agendano', 'agendadesc', null]] as [$file, $table, $code, $desc, $status]) {
            $rows = [];
            foreach ($this->rows("{$dir}/{$file}.csv") as $r) {
                $rows[] = ['code' => (int) $r[$code], 'description' => $this->s($r[$desc] ?? null, 60) ?? '-',
                    'is_active' => $status === null || ($r[$status] ?? '') === '' ? true : $this->b($r[$status])] + $stamp;
            }
            $upsert($table, $rows, ['code']);
            $report[$file] = count($rows);
        }

        $rows = [];
        foreach ($this->rows("{$dir}/Pur_SupAssesmentmaster.csv") as $r) {
            $rows[] = ['code' => (int) $r['assesmentid'], 'description' => $this->s($r['assesmentdesc'] ?? null, 40) ?? '-', 'assessment_type' => (int) $r['assementtype'],
                'criteria_ref' => $this->i($r['criteriaref'] ?? null), 'is_active' => $this->b($r['status'] ?? null)] + $stamp;
        }
        $upsert('pur_assessment_methods', $rows, ['code']);
        $report['Assessment methods'] = count($rows);

        $rows = [];
        foreach ($this->rows("{$dir}/Miscelleneous_Activity.csv") as $r) {
            $active = trim((string) ($r['miscelleneous_activity_active'] ?? ''));
            $rows[trim($r['miscelleneous_activity_code'])] = ['code' => trim($r['miscelleneous_activity_code']), 'description' => $this->s($r['miscelleneous_activity_description'] ?? null, 40) ?? '-',
                'nature_code' => $this->s($r['natureofpurchasecode'] ?? null, 4), 'is_active' => $active === '' ? true : $this->b($active)] + $stamp;
        }
        $upsert('pur_misc_activities', $rows, ['code']);
        $report['Miscellaneous activities'] = count($rows);

        // ---- Part group assignment
        $suppliers = DB::table('pur_suppliers')->pluck('id', 'code');
        $rows = [];
        foreach ($this->rows("{$dir}/Vendorgroupmaster.csv") as $r) {
            if (($id = $suppliers[trim($r['vendorcode'])] ?? null) !== null) {
                $rows[$id.'|'.trim($r['part_group_code']).'|'.trim($r['part_sub_group_code'])] = ['supplier_id' => $id, 'group_code' => trim($r['part_group_code']),
                    'sub_group_code' => trim($r['part_sub_group_code'])] + $stamp;
            }
        }
        $upsert('pur_supplier_groups', $rows, ['supplier_id', 'group_code', 'sub_group_code']);
        $report['Supplier part groups'] = count($rows);

        $rows = [];
        foreach ($this->rows("{$dir}/PartMaster.csv") as $r) {
            if (($code = $this->s($r['partcode'] ?? null, 30)) !== null && trim((string) ($r['part_group_code'] ?? '')) !== '') {
                $rows[$code] = ['part_code' => $code, 'group_code' => trim($r['part_group_code']), 'sub_group_code' => $this->s($r['part_sub_group_code'] ?? null, 4),
                    'updated_by_code' => $this->s($r['createdbyempcode'] ?? null, 20)] + $stamp;
            }
        }
        $upsert('pur_part_code_groups', $rows, ['part_code']);
        $report['Part code groups'] = count($rows);

        // ---- Resource part mapping
        $rows = [];
        foreach ($this->rows("{$dir}/Rescastpartmap.csv") as $r) {
            $rows[trim($r['rpartcode']).'|'.trim($r['cpartcode'])] = ['resource_part_code' => trim($r['rpartcode']), 'component_part_code' => trim($r['cpartcode']),
                'created_by_code' => $this->s($r['createdempcode'] ?? null, 20)] + $stamp;
        }
        $upsert('pur_resource_maps', $rows, ['resource_part_code', 'component_part_code']);
        $report['Resource part maps'] = count($rows);

        // ---- Supplier evaluation
        $count = 0;
        foreach ($this->rows("{$dir}/Pur_supeval.csv") as $r) {
            $supplierId = $suppliers[trim($r['supcode'])] ?? null;
            if ($supplierId === null) {
                continue;
            }
            $values = ['supplier_id' => $supplierId, 'assessment_type' => (int) $r['assesmenttype'], 'request_date' => $this->d($r['assesmentrequestdate']) ?? now()->toDateString(),
                'critical' => $this->b($r['criticalitycode'] ?? null), 'method_requested' => $this->i($r['metodofassesmentreq'] ?? null), 'supply_chain_control' => $this->b($r['typeofextent'] ?? null),
                'status' => (int) ($r['evalstatus'] ?? 0), 'status_date' => $this->d($r['statusdate'] ?? null), 'method' => $this->i($r['metodofassesment'] ?? null),
                'next_date' => $this->d($r['nextassementdate'] ?? null), 'next_flag' => $this->b($r['nextassessflag'] ?? null), 'remarks' => $this->s($r['remarks'] ?? null, 300),
                'frequency' => $this->i($r['frequency'] ?? null), 'po_no' => $this->s($r['ponumber'] ?? null, 16), 'agenda' => $this->i($r['agenda'] ?? null),
                'process_validation' => $this->i($r['processvalreq'] ?? null), 'purchase_by' => $this->s($r['purchaseupdateby'] ?? null, 20), 'purchase_on' => $this->d($r['purchaseupdateon'] ?? null),
                'quality_by' => $this->s($r['qualityupdatedby'] ?? null, 20), 'quality_on' => $this->d($r['qualityupdatedon'] ?? null), 'updated_at' => $now];
            DB::table('pur_evaluations')->updateOrInsert(['number' => trim($r['assesmentnum'])], $values + ['created_at' => $now]);
            $count++;
        }
        $evaluations = DB::table('pur_evaluations')->pluck('id', 'number');
        $scopes = [];
        foreach ($this->rows("{$dir}/Pur_Supevalscope.csv") as $r) {
            if (($id = $evaluations[trim($r['assesmentnum'])] ?? null) !== null) {
                $scopes[$id][] = ['evaluation_id' => $id, 'group_code' => trim($r['part_group_code']), 'sub_group_code' => trim($r['part_sub_group_code']),
                    'status' => (int) ($r['status'] ?? 0), 'grn_no' => $this->s($r['grnum'] ?? null, 12)] + $stamp;
            }
        }
        $points = [];
        foreach ($this->rows("{$dir}/Pur_Supevalpoints.csv") as $r) {
            if (($id = $evaluations[trim($r['assesmentnum'])] ?? null) !== null) {
                $points[$id][] = ['evaluation_id' => $id, 'criteria' => (int) $r['criteriaid'], 'total_points' => $this->i($r['totalpts'] ?? null), 'min_points' => $this->i($r['minpts'] ?? null),
                    'actual_points' => $this->i($r['actpts'] ?? null), 'grn_no' => $this->s($r['grnnum'] ?? null, 12), 'document_ok' => $this->b($r['documentst'] ?? null)] + $stamp;
            }
        }
        DB::table('pur_evaluation_scopes')->whereIn('evaluation_id', array_keys($scopes))->delete();
        DB::table('pur_evaluation_points')->whereIn('evaluation_id', array_keys($points))->delete();
        foreach (array_chunk(array_merge(...array_values($scopes ?: [[]])), 500) as $chunk) {
            DB::table('pur_evaluation_scopes')->insert($chunk);
        }
        foreach (array_chunk(array_merge(...array_values($points ?: [[]])), 500) as $chunk) {
            DB::table('pur_evaluation_points')->insert($chunk);
        }
        $report['Supplier evaluations'] = $count;
        $report['Evaluation scope lines'] = array_sum(array_map('count', $scopes));

        // ---- MOQ / EOQ / ROL
        $rows = [];
        foreach ($this->rows("{$dir}/LeadTime.csv") as $r) {
            if (($part = $this->s($r['partnum'] ?? null, 60)) !== null) {
                $rows[$part] = ['part_number' => $part, 'lead_days' => $this->i($r['leaddays'] ?? null), 'user_lead_days' => $this->i($r['userleaddays'] ?? null),
                    'calc_lead_days' => $this->i($r['calcleaddays'] ?? null), 'eoq' => $this->i($r['economicorderquantity'] ?? null),
                    'updated_by_code' => $this->s($r['updatedempcode'] ?? null, 20)] + $stamp;
            }
        }
        $upsert('pur_lead_times', $rows, ['part_number']);
        $report['Lead times'] = count($rows);

        // ---- Expediting on PO lines
        $lineIds = DB::table('pur_order_lines')->join('pur_orders', 'pur_orders.id', '=', 'pur_order_lines.order_id')
            ->get(['pur_order_lines.id', 'pur_orders.po_no', 'pur_order_lines.line_no'])->mapWithKeys(fn ($l) => [$l->po_no.'|'.$l->line_no => $l->id]);
        $updates = [];
        foreach ($this->rows("{$dir}/POPartDetails.csv") as $r) {
            if (($id = $lineIds[trim($r['ponum']).'|'.(int) $r['partsno']] ?? null) !== null) {
                $history = array_values(array_filter(array_map(fn ($c) => ($d = $this->d($r[$c] ?? null)) ? ['date' => $d] : null,
                    ['posupplierdate0', 'posupplierdate1', 'posupplierdate2', 'posupplierdate3'])));
                $updates[$id] = ['delay_reason' => $this->s($r['reasonfordelay'] ?? null, 22), 'supplier_date_history' => $history ? json_encode($history) : null];
            }
        }
        foreach ($this->rows("{$dir}/Pur_SupOAAck.csv") as $r) {
            if (($id = $lineIds[trim($r['ponumber']).'|'.(int) $r['partsno']] ?? null) !== null) {
                $updates[$id] = ($updates[$id] ?? []) + ['oa_entered_by' => $this->s($r['oaenteredby'] ?? null, 20), 'oa_received_on' => $this->d($r['oarecddate'] ?? null),
                    'date_entered_by' => $this->s($r['deldateenterby'] ?? null, 20), 'date_entered_on' => $this->d($r['deldateenterdate'] ?? null),
                    'excess_remarks' => $this->s($r['excessremarks'] ?? null, 250)];
            }
        }
        foreach ($this->rows("{$dir}/POsupplierstatus.csv") as $r) {
            if (($id = $lineIds[trim($r['ponum']).'|'.(int) $r['partsno']] ?? null) !== null) {
                $updates[$id] = ['supplier_status' => $this->s($r['supplierstatus'] ?? null, 60), 'lc_dap_ct3' => $this->s($r['lc_dap_ct3'] ?? null, 30)] + ($updates[$id] ?? []);
            }
        }
        foreach ($this->rows("{$dir}/Pur_Expcriticalpo.csv") as $r) {
            if (($id = $lineIds[trim($r['ponum']).'|'.(int) $r['partsno']] ?? null) !== null) {
                $updates[$id] = ['critical' => $this->b($r['critical'] ?? null)] + ($updates[$id] ?? []);
            }
        }
        foreach ($updates as $id => $values) {
            DB::table('pur_order_lines')->where('id', $id)->update(array_filter($values, fn ($v) => $v !== null) + ['updated_at' => $now]);
        }
        $report['PO lines with expediting data'] = count($updates);

        // ---- Advance payments
        $units = DB::table('pur_orders')->pluck('unit', 'po_no');
        $count = 0;
        foreach ($this->rows("{$dir}/Pur_Advrequest.csv") as $r) {
            $no = trim($r['advreqnumber']);
            DB::table('pur_advance_requests')->updateOrInsert(['number' => $no], [
                'unit' => $units[trim($r['ponumber'])] ?? 1, 'request_date' => $this->d($r['advreqdate']) ?? now()->toDateString(), 'po_no' => trim($r['ponumber']),
                'basic_amount' => $this->n($r['basicamt'] ?? null) ?? 0, 'other_amount' => $this->n($r['otheramt'] ?? null) ?? 0, 'tax_amount' => $this->n($r['taxamt'] ?? null) ?? 0,
                'advance_amount' => $this->n($r['advamt'] ?? null) ?? 0, 'proforma_no' => $this->s($r['proformanum'] ?? null, 30), 'proforma_date' => $this->d($r['proformadate'] ?? null),
                'requested_by' => $this->s($r['advrequestedby'] ?? null, 20), 'remarks' => $this->s($r['remarks'] ?? null, 100),
                'hod_status' => $this->i($r['approvalstatushod'] ?? null), 'hod_by' => $this->s($r['approvalhod'] ?? null, 20), 'hod_on' => $this->d($r['approvalhoddate'] ?? null),
                'hod_remarks' => $this->s($r['approvalhodremarks'] ?? null, 100), 'accounts_status' => $this->i($r['approvalstatusacc'] ?? null),
                'accounts_by' => $this->s($r['approvalacc'] ?? null, 20), 'accounts_on' => $this->d($r['approvalaccdate'] ?? null),
                'accounts_remarks' => $this->s($r['approvalaccremarks'] ?? null, 100), 'updated_at' => $now, 'created_at' => $now]);
            $id = DB::table('pur_advance_requests')->where('number', $no)->value('id');
            DB::table('pur_advance_payments')->where('request_id', $id)->delete();
            if ($this->n($r['paymentamount'] ?? null) !== null && $this->d($r['paymentdate'] ?? null) !== null) {
                DB::table('pur_advance_payments')->insert(['request_id' => $id, 'payment_date' => $this->d($r['paymentdate']), 'reference' => $this->s($r['paymentrefno'] ?? null, 30) ?? '-',
                    'amount' => $r['paymentamount'], 'entered_by' => $this->s($r['paymentupdateempcode'] ?? null, 20)] + $stamp);
            }
            $count++;
        }
        $requests = DB::table('pur_advance_requests')->pluck('id', 'number');
        foreach ($this->rows("{$dir}/Pur_Advrequestaddpayment.csv") as $r) {
            if (($id = $requests[trim($r['advreqnumber'])] ?? null) !== null && $this->n($r['paymentamount'] ?? null) !== null) {
                DB::table('pur_advance_payments')->insert(['request_id' => $id, 'payment_date' => $this->d($r['paymentdate']) ?? now()->toDateString(),
                    'reference' => $this->s($r['paymentrefno'] ?? null, 30) ?? '-', 'amount' => $r['paymentamount'], 'entered_by' => $this->s($r['paymentupdateempcode'] ?? null, 20)] + $stamp);
            }
        }
        $report['Advance requests'] = $count;

        // ---- Amendment history
        $count = 0;
        foreach ($this->rows("{$dir}/Pur_POAmendHistory.csv") as $r) {
            $flags = array_keys(array_filter(['qty' => $this->b($r['qtyflag'] ?? null), 'price' => $this->b($r['priceflag'] ?? null), 'delivery_date' => $this->b($r['deldateflag'] ?? null),
                'notes' => $this->b($r['ponotesflag'] ?? null), 'terms' => $this->b($r['tndcflag'] ?? null), 'short_close' => $this->b($r['shortcloseflag'] ?? null)]));
            $count += DB::table('pur_orders')->where('po_no', trim($r['amendnum']))->update(['amend_reason_code' => $this->i($r['remarks'] ?? null), 'amend_flags' => json_encode($flags),
                'amend_reason' => $this->s($r['amendnotes'] ?? null, 300) ?? DB::raw('amend_reason'), 'updated_at' => $now]);
        }
        $report['PO amendments'] = $count;

        foreach ($report as $label => $n) {
            $this->info("{$label}: {$n}");
        }

        return self::SUCCESS;
    }
}
