<?php

namespace Modules\Stores\Console;

use App\Support\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports old outward documents for viewing and for what is still open: issue slips, return notes, all DC types and their
 * returns, part changes, stock accuracy. No stock moves here: the imported balances already include them.
 * Matched on document number, so safe to run again.
 */
class ImportOldStoresOutward extends Command
{
    protected $signature = 'stores:import-old-outward {folder} {--unit=1}';

    protected $description = 'Import issue slips, DCs and stock documents from the old ERP';

    public function handle(): int
    {
        $dir = rtrim($this->argument('folder'), '/\\');
        $unit = (int) $this->option('unit');
        $now = now();
        $s = fn ($v, int $max = 255) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);
        $d = fn ($v) => ($v = trim((string) $v)) === '' || str_starts_with($v, '1900') ? null : Carbon::parse($v)->toDateString();
        $n = fn ($v) => is_numeric(trim((string) $v)) ? (float) $v : 0.0;
        $rows = fn (string $file) => CsvReader::rows("{$dir}/{$file}.csv");
        $suppliers = DB::table('pur_suppliers')->get(['id', 'code', 'name'])->keyBy('code');
        $orders = DB::table('pur_orders')->pluck('id', 'po_no');
        $orderSuppliers = DB::table('pur_orders as o')->join('pur_suppliers as s', 's.id', '=', 'o.supplier_id')->get(['o.po_no', 's.id', 's.name'])->keyBy('po_no');
        $transporter = fn ($id) => DB::table('str_transporters')->where('id', (int) $n($id))->value('id');

        // Issue slips
        $oldIssues = [];
        foreach ($rows('IssIssMaster') as $r) {
            $oldIssues[] = trim($r['ississuenum']);
            DB::table('str_issues')->updateOrInsert(['issue_no' => trim($r['ississuenum'])], ['unit' => $unit, 'iss_no' => trim($r['issnum']), 'serial_no' => $s($r['issserialno'], 40), 'issue_date' => $d($r['ississuedate']) ?? $now->toDateString(),
                'issued_to_code' => $s($r['isstoempcode'], 20), 'issued_by_code' => $s($r['issbyempcode'], 20), 'remarks' => $s($r['isstoremarks'], 300), 'updated_at' => $now]);
        }
        $issues = DB::table('str_issues')->pluck('id', 'issue_no');
        DB::table('str_issue_lines')->whereIn('issue_id', $issues->only($oldIssues)->values())->delete();
        $lines = [];
        foreach ($rows('ISSIssDetails') as $r) {
            if (isset($issues[trim($r['ississuenum'])])) {
                $lines[] = ['issue_id' => $issues[trim($r['ississuenum'])], 'sno' => (int) $n($r['isssno']), 'part_number' => trim($r['partnum']), 'qty' => $n($r['qtyiss']), 'unit_value' => $n($r['unitvalue'])];
            }
        }
        foreach (array_chunk($lines, 500) as $chunk) {
            DB::table('str_issue_lines')->insert($chunk);
        }
        foreach ($rows('RETMaster') as $r) {
            DB::table('str_return_notes')->updateOrInsert(['ret_no' => trim($r['retnum'])], ['unit' => $unit, 'ret_date' => $d($r['retdate']) ?? $now->toDateString(), 'issue_id' => $issues[trim((string) $r['ississuenum'])] ?? null, 'issue_no' => $s($r['ississuenum'], 20), 'iss_no' => $s($r['issnum'], 20),
                'serial_no' => $s($r['serialnum'], 40), 'reason' => $s($r['remarks'], 200), 'raised_by_code' => $s($r['retempcode'], 20), 'accepted' => in_array(strtolower((string) $r['stores_accepted_return']), ['true', '1'], true), 'accepted_by_code' => $s($r['stores_recd_empcode'], 20),
                'accepted_on' => $d($r['stores_recd_date']), 'updated_at' => $now]);
        }

        // Delivery challans
        $saveDc = function (string $no, array $v) use ($unit, $now) {
            DB::table('str_dcs')->updateOrInsert(['dc_no' => $no], $v + ['unit' => $unit, 'updated_at' => $now]);

            return DB::table('str_dcs')->where('dc_no', $no)->value('id');
        };
        // A DC with a placeholder supplier (XXXX) takes the supplier of its PO
        $sup = function ($code, $po = null) use ($suppliers, $orderSuppliers, $s) {
            $row = $suppliers[trim((string) $code)] ?? $orderSuppliers[(string) $po] ?? null;

            return ['supplier_id' => $row->id ?? null, 'supplier_name' => $row->name ?? $s($code, 120)];
        };

        // Line rejections
        $lrSupplier = fn ($code) => $suppliers[trim((string) $code)]->id ?? null;
        foreach ($rows('LineRej') as $r) {
            $part = trim($r['partnum']);
            $issued = trim((string) $r['issnum']) === 'Stock' ? null : $s($r['issnum'], 20);
            DB::table('str_line_rejections')->updateOrInsert(['lr_no' => trim($r['lrno'])], ['unit' => $unit, 'lr_date' => $d($r['lrdt']) ?? $now->toDateString(), 'source' => $s($r['assystock'], 1) ?? 'S', 'iss_no' => $issued, 'issue_no' => $s($r['ississuenum'], 20), 'issue_line_id' => null, 'part_number' => $part, 'batch_no' => $s($r['partbatchnum'], 40),
                'qty' => $n($r['qtyrej']), 'unit_value' => (float) DB::table('str_stock')->where('unit', $unit)->where('part_number', $part)->value('unit_value'), 'rejected_by_code' => $s($r['rejemp'], 20), 'remarks' => $s($r['remarks'], 300), 'supplier_id' => $lrSupplier($r['vendorcode']), 'supplier_ref' => $s($r['vendorrefno'], 40),
                'sup_replace' => $n($r['supreplace']), 'rw_in_house' => $n($r['rwinhouse']), 'rw_supplier' => $n($r['rwsupplier']), 'ret_rm_supplier' => $n($r['retrmsup']), 'rm_scrap' => $n($r['rmscrap']), 'ret_mc_supplier' => $n($r['retmcsup']), 'app_concession' => $n($r['appconreq']), 'purchase_by_code' => $s($r['puremp'], 20), 'purchase_on' => $d($r['purdate']),
                'qty_rework' => $n($r['qtyinhrw']), 'qty_scrap' => $n($r['qtyscrap']), 'qty_nrdc' => $n($r['qtynrdc']), 'qty_dc_return' => $n($r['qtydcret']), 'qty_use_as_is' => $n($r['qtyuseasit']) + $n($r['qtyuseasitassy']), 'cause_purchase' => $n($r['purchasermdefect']), 'cause_quality' => $n($r['qualityprocess']), 'cause_assembly' => $n($r['assemblyhandling']),
                'qa_by_code' => $s($r['qarejemp'], 20), 'qa_on' => $d($r['qadate']), 'qa_remarks' => $s($r['qaremarks'], 300), 'rework_entered' => $n($r['inhrwenteredstk']), 'scrap_entered' => $n($r['scrapenteredstk']), 'nrdc_entered' => $n($r['nrdcenteredstk']), 'dc_return_entered' => $n($r['dcretenteredstk']), 'updated_at' => $now]);
        }
        $rejections = DB::table('str_line_rejections')->pluck('id', 'lr_no');
        $dcLines = [];
        foreach ($rows('M_DCMaster') as $r) {
            $no = trim($r['dcnum']);
            $po = $s($r['poref'], 20);
            $ref = $s($r['grnref'], 20);
            $againstLr = str_starts_with((string) $ref, 'LR');
            $id = $saveDc($no, ['dc_type' => str_starts_with($no, 'FCC-DC') ? 'returnable' : 'non_returnable', 'dc_date' => $d($r['dcdate']) ?? $now->toDateString(), 'po_no' => $po, 'grn_no' => $againstLr ? null : $ref, 'line_rejection_id' => $againstLr ? ($rejections[$ref] ?? null) : null, 'line_rejection_no' => $againstLr ? $ref : null,
                'debit_note_no' => $s($r['debitnoteno'], 40), 'debit_note_date' => $d($r['debitnotedate']), 'order_id' => $orders[$po] ?? null, 'transporter_id' => $transporter($r['transporterid']),
                'lr_no' => $s($r['lrno'], 40), 'eway_bill_no' => $s($r['ewaybillno'], 30), 'remarks' => $s($r['remarks'], 300), 'taxable_value' => $n($r['tassvalue']), 'created_by_code' => $s($r['dcretempcode'], 20)] + $sup($r['vendorcode'], $po));
            $dcLines[$no] = $id;
        }
        foreach ($rows('DCMaster') as $r) {
            $no = trim($r['dcnum']);
            $po = $s($r['poref'], 20);
            $dcLines[$no] = $saveDc($no, ['dc_type' => 'subcontract', 'dc_date' => $d($r['dcdate']) ?? $now->toDateString(), 'po_no' => $po, 'order_id' => $orders[$po] ?? null, 'transporter_id' => $transporter($r['transporterid']), 'lr_no' => $s($r['lrno'], 40),
                'eway_bill_no' => $s($r['ewaybillno'], 30), 'remarks' => $s($r['remarks'], 300), 'taxable_value' => $n($r['tassvalue']), 'created_by_code' => $s($r['dcempcode'], 20)] + $sup($r['vendorcode'], $po));
        }
        foreach ($rows('RWDcMaster') as $r) {
            $no = trim($r['rwdcno']);
            $po = $s($r['ponum'], 20);
            $dcLines[$no] = $saveDc($no, ['dc_type' => 'rework', 'dc_date' => $d($r['rwdcdate']) ?? $now->toDateString(), 'po_no' => $po, 'grn_no' => $s($r['grnum'], 20), 'order_id' => $orders[$po] ?? null, 'transporter_id' => $transporter($r['transporterid']), 'lr_no' => $s($r['lrno'], 40),
                'eway_bill_no' => $s($r['ewaybillno'], 30), 'remarks' => $s($r['remarks'], 300), 'taxable_value' => $n($r['tassvalue']), 'created_by_code' => $s($r['rwempcode'], 20)] + $sup($r['acvendorcode'], $po));
        }
        foreach ($rows('Manualdcmaster') as $r) {
            $no = trim($r['dcno']);
            $dcLines[$no] = $saveDc($no, ['dc_type' => 'manual', 'dc_date' => $d($r['dcdate']) ?? $now->toDateString(), 'eway_bill_no' => $s($r['ewaybillno'], 30), 'remarks' => $s($r['remarks'], 300), 'created_by_code' => $s($r['requesterempcode'], 20)] + $sup($r['vendorcode']));
        }
        DB::table('str_dc_lines')->whereIn('dc_id', array_values($dcLines))->delete();
        $out = [];
        foreach ($rows('M_DCPartDetails') as $r) {
            if (isset($dcLines[trim($r['dcnum'])])) {
                $out[] = ['dc_id' => $dcLines[trim($r['dcnum'])], 'sno' => (int) $n($r['dcsno']), 'part_number' => trim($r['partnum']), 'description' => null, 'batch_no' => $s($r['batchno'], 40), 'qty' => $n($r['partqtysent']), 'unit_value' => $n($r['partunitvalue']), 'returned_qty' => $n($r['retqty']), 'po_line_no' => null, 'output_part' => null, 'input_per_output' => 1, 'grn_qty' => 0];
            }
        }
        foreach ($rows('DCPartDetails') as $r) {
            if (isset($dcLines[trim($r['dcnum'])])) {
                $out[] = ['dc_id' => $dcLines[trim($r['dcnum'])], 'sno' => (int) $n($r['dcsno']), 'part_number' => trim($r['partnum']), 'description' => null, 'batch_no' => $s($r['batchno'], 40), 'qty' => $n($r['partqty']), 'unit_value' => $n($r['partunitvalue']), 'returned_qty' => $n($r['dcreturnqty']), 'po_line_no' => (int) $n($r['partsnof']), 'output_part' => $s($r['partnumf'], 60), 'input_per_output' => $n($r['inputperoutput']) ?: 1, 'grn_qty' => $n($r['grnqty'])];
            }
        }
        foreach ($rows('RWDcPartDetails') as $r) {
            if (isset($dcLines[trim($r['rwdcno'])])) {
                $out[] = ['dc_id' => $dcLines[trim($r['rwdcno'])], 'sno' => (int) $n($r['rwslno']), 'part_number' => trim($r['partnum']), 'description' => null, 'batch_no' => $s($r['heatno'], 40), 'qty' => $n($r['rwdcqty']), 'unit_value' => $n($r['unitvalue']), 'returned_qty' => $n($r['retgrnqty']) + $n($r['retdcqty']), 'po_line_no' => (int) $n($r['poslno']), 'output_part' => null, 'input_per_output' => 1, 'grn_qty' => 0];
            }
        }
        foreach ($rows('Manualdcdetails') as $r) {
            if (isset($dcLines[trim($r['dcno'])])) {
                $out[] = ['dc_id' => $dcLines[trim($r['dcno'])], 'sno' => (int) $n($r['sno']), 'part_number' => '', 'description' => $s($r['description'], 255), 'batch_no' => null, 'qty' => $n($r['quantity']), 'unit_value' => $n($r['value']), 'returned_qty' => 0, 'po_line_no' => null, 'output_part' => null, 'input_per_output' => 1, 'grn_qty' => 0];
            }
        }
        DB::table('str_dc_lines')->insert($out);

        // What refused GRN quantity has already gone out on DCs
        $sent = DB::table('str_dc_lines as l')->join('str_dcs as c', 'c.id', '=', 'l.dc_id')->whereIn('c.dc_type', ['rework', 'non_returnable'])->whereNotNull('c.grn_no')
            ->groupBy('c.grn_no', 'c.dc_type', 'l.part_number')->selectRaw('c.grn_no, c.dc_type, l.part_number, SUM(l.qty) as qty')->get();
        foreach ($sent as $l) {
            $grnId = DB::table('str_grns')->where('grn_no', $l->grn_no)->value('id');
            DB::table('str_grn_lines')->where('grn_id', $grnId)->where('part_number', $l->part_number)->update([$l->dc_type === 'rework' ? 'rework_dc_qty' : 'nrdc_dc_qty' => $l->qty]);
        }

        // DC returns
        foreach ($rows('M_DC_RetMaster') as $r) {
            if (isset($dcLines[trim($r['dcnum'])])) {
                DB::table('str_dc_returns')->updateOrInsert(['ret_no' => trim($r['retnum'])], ['unit' => $unit, 'dc_id' => $dcLines[trim($r['dcnum'])], 'ret_date' => $d($r['retdate']) ?? $now->toDateString(), 'supplier_dc_no' => $s($r['sdcno'], 40), 'supplier_dc_date' => $d($r['sdcdate']), 'reason' => $s($r['remarks'], 200),
                    'transporter_id' => $transporter($r['transporterid']), 'lr_no' => $s($r['lrno'], 40), 'needs_qa' => str_starts_with(trim($r['dcnum']), 'FCC-DC'), 'qa_by_code' => $s($r['qa_empcode'] ?? null, 20), 'qa_on' => $d($r['qa_date'] ?? null), 'qa_remarks' => $s($r['qa_remarks'] ?? null, 300), 'created_by_code' => $s($r['mdcretempcode'], 20), 'updated_at' => $now]);
            }
        }
        foreach ($rows('RetDcMaster') as $r) {
            // Some old headers carry a DC number that does not exist; the PO still finds the DC
            $dcId = $dcLines[trim((string) $r['dcnum'])] ?? DB::table('str_dcs')->where('dc_type', 'subcontract')->where('po_no', trim((string) $r['ponum']))->value('id');
            if ($dcId !== null) {
                DB::table('str_dc_returns')->updateOrInsert(['ret_no' => trim($r['retdcnum'])], ['unit' => $unit, 'dc_id' => $dcId, 'ret_date' => $d($r['retdcdate']) ?? $now->toDateString(), 'supplier_dc_no' => $s($r['vendcno'], 40), 'supplier_dc_date' => $d($r['vendcdate']), 'reason' => $s($r['remarks'], 200),
                    'transporter_id' => $transporter($r['transporterid']), 'lr_no' => $s($r['lrno'], 40), 'created_by_code' => $s($r['retdcempcode'], 20), 'updated_at' => $now]);
            }
        }

        // Manual DC returns
        foreach ($rows('Manualretdcmaster') as $r) {
            if (isset($dcLines[trim((string) $r['dcno'])])) {
                DB::table('str_dc_returns')->updateOrInsert(['ret_no' => trim($r['retdcno'])], ['unit' => $unit, 'dc_id' => $dcLines[trim($r['dcno'])], 'ret_date' => $d($r['retdcdate']) ?? $now->toDateString(), 'supplier_dc_no' => trim($r['retdcno']), 'reason' => $s($r['remarks'], 200), 'updated_at' => $now]);
            }
        }

        // What came back, line by line
        $returns = DB::table('str_dc_returns')->get(['id', 'ret_no', 'dc_id'])->keyBy('ret_no');
        $backLines = [];
        foreach ($rows('M_DC_RetPartDetails') as $r) {
            $backLines[] = [trim($r['retnum']), ['part_number' => trim($r['partnum'])], $n($r['qtyret']), ['acc_qty' => $n($r['accqty']), 'scrap_qty' => $n($r['scrapqty']), 'nrdc_qty' => $n($r['nrdcqty'])]];
        }
        foreach ($rows('RetDcPartDetails') as $r) {
            $no = trim($r['retdcnum']);
            $match = ['part_number' => trim($r['partnumr']), 'output_part' => trim($r['partnum'])];
            if (! isset($returns[$no])) { // lines with no header in the old data: the DC line still tells which DC it was
                $dc = DB::table('str_dc_lines as l')->join('str_dcs as c', 'c.id', '=', 'l.dc_id')->where('c.dc_type', 'subcontract')->where($match)->first(['c.id', 'c.unit', 'c.dc_date']);
                if ($dc !== null) {
                    DB::table('str_dc_returns')->updateOrInsert(['ret_no' => $no], ['unit' => $dc->unit, 'dc_id' => $dc->id, 'ret_date' => $dc->dc_date, 'supplier_dc_no' => $no, 'reason' => 'Header missing in the old data', 'updated_at' => $now]);
                    $returns[$no] = DB::table('str_dc_returns')->where('ret_no', $no)->first(['id', 'ret_no', 'dc_id']);
                }
            }
            $backLines[] = [$no, $match, $n($r['rawqty']), []];
        }
        foreach ($rows('manualretdcdetails') as $r) {
            $backLines[] = [trim($r['retdcno']), ['description' => trim((string) $r['description'])], $n($r['quantity']), []];
        }
        DB::table('str_dc_return_lines')->whereIn('dc_return_id', $returns->only(array_unique(array_column($backLines, 0)))->pluck('id'))->delete();
        $unmatched = 0;
        foreach ($backLines as [$no, $match, $qty, $qa]) {
            $line = isset($returns[$no]) ? DB::table('str_dc_lines')->where('dc_id', $returns[$no]->dc_id)->where($match)->value('id') : null;
            if ($line === null) {
                $unmatched++;

                continue;
            }
            DB::table('str_dc_return_lines')->insert($qa + ['dc_return_id' => $returns[$no]->id, 'dc_line_id' => $line, 'qty' => $qty]);
        }
        // The old retqty column was never kept up on these DCs: the return details are the truth, as in the old MRP
        foreach (DB::table('str_dc_lines as l')->join('str_dcs as c', 'c.id', '=', 'l.dc_id')->whereIn('c.dc_type', ['manual', 'returnable'])->get(['l.id']) as $l) {
            DB::table('str_dc_lines')->where('id', $l->id)->update(['returned_qty' => (float) DB::table('str_dc_return_lines')->where('dc_line_id', $l->id)->sum('qty')]);
        }

        // Return notes and line rejections against old issue slips
        $notes = DB::table('str_return_notes')->get(['id', 'ret_no', 'issue_id', 'accepted'])->keyBy('ret_no');
        $oldNotes = [];
        foreach ($rows('RETPartDetails') as $r) {
            $note = $notes[trim($r['retnum'])] ?? null;
            $line = $note?->issue_id ? DB::table('str_issue_lines')->where('issue_id', $note->issue_id)->where('sno', (int) $n($r['retissslno']))->first() : null;
            if ($line === null) {
                $unmatched++;

                continue;
            }
            $oldNotes[$note->id][] = ['return_note_id' => $note->id, 'issue_line_id' => $line->id, 'part_number' => trim($r['partnum']), 'qty' => $n($r['qtyret'])];
        }
        DB::table('str_return_note_lines')->whereIn('return_note_id', array_keys($oldNotes))->delete();
        foreach ($oldNotes as $noteId => $noteLines) {
            DB::table('str_return_note_lines')->insert($noteLines);
            if ($notes->firstWhere('id', $noteId)->accepted) {
                foreach ($noteLines as $l) {
                    DB::table('str_issue_lines')->where('id', $l['issue_line_id'])->increment('qty_returned', $l['qty']);
                }
            }
        }
        foreach (DB::table('str_line_rejections')->whereNotNull('issue_no')->whereNull('issue_line_id')->get() as $lr) {
            $line = isset($issues[$lr->issue_no]) ? DB::table('str_issue_lines')->where('issue_id', $issues[$lr->issue_no])->where('part_number', $lr->part_number)->first() : null;
            if ($line !== null) {
                DB::table('str_line_rejections')->where('id', $lr->id)->update(['issue_line_id' => $line->id]);
                DB::table('str_issue_lines')->where('id', $line->id)->increment('qty_line_rejected', (float) $lr->qty);
            }
        }

        // Finish goods to components
        foreach ($rows('FGtocomponentsmaster') as $r) {
            $iss = trim((string) $r['issnum']);
            DB::table('str_fg_components')->updateOrInsert(['fg_no' => trim($r['fgcompno'])], ['unit' => $unit, 'fg_date' => $d($r['fgcompdate']) ?? $now->toDateString(), 'iss_no' => $iss, 'serial_no' => DB::table('str_issue_orders')->where('iss_no', $iss)->value('serial_no'), 'qty' => $n($r['fgcqty']), 'remarks' => $s($r['remarks'], 300),
                'raised_by_code' => $s($r['fgcompempcode'], 20), 'stores_by_code' => $s($r['storesreceivedby'], 20), 'stores_on' => $d($r['storesreceiveddt']), 'updated_at' => $now]);
        }
        $fgs = DB::table('str_fg_components')->pluck('id', 'fg_no');
        $fgLines = collect($rows('FGtocomponentsdetail'))->filter(fn ($r) => isset($fgs[trim((string) $r['fgcompno'])]));
        DB::table('str_fg_component_lines')->whereIn('fg_id', $fgs->only($fgLines->pluck('fgcompno')->map(fn ($v) => trim($v))->unique()->all())->values())->delete();
        foreach ($fgLines as $r) {
            DB::table('str_fg_component_lines')->insert(['fg_id' => $fgs[trim($r['fgcompno'])], 'sno' => (int) $n($r['slno']), 'part_number' => trim((string) $r['partnum']), 'issued_qty' => $n($r['qtyissued']), 'stock_qty' => $n($r['qtyconvertedtostock'])]);
        }

        // Stock documents
        foreach ($rows('ChangePartNum') as $r) {
            DB::table('str_part_changes')->updateOrInsert(['chg_no' => trim($r['chgcode'])], ['unit' => $unit, 'chg_date' => $d($r['chgdate']) ?? $now->toDateString(), 'from_part' => trim($r['chgfrompart']), 'to_part' => trim($r['chgtopart']), 'from_qty' => $n($r['fromqty']), 'to_qty' => $n($r['toqty']),
                'remarks' => $s($r['remarks'], 300), 'raised_by_code' => $s($r['changebyempcode'], 20), 'approved_by_code' => $s($r['approvalempcode'], 20), 'approved_on' => $d($r['approvaldate']) ?? $d($r['chgdate']), 'updated_at' => $now]);
        }
        foreach ($rows('StockAccuracy') as $r) {
            DB::table('str_adjustments')->updateOrInsert(['adj_no' => trim($r['phcode']), 'part_number' => trim($r['partnum'])], ['unit' => $unit, 'adj_date' => $d($r['phdate']) ?? $now->toDateString(), 'qty_in' => $n($r['qtyreceived']), 'qty_out' => $n($r['qtyissued']), 'unit_value' => $n($r['unitvalue']),
                'remarks' => $s($r['remarks'], 300), 'created_by_code' => $s($r['accuracyempcode'], 20)]);
        }
        $this->info(count($issues).' issue slips, '.count($lines).' lines; '.count($dcLines).' DCs, '.count($out).' DC lines; '.count($rejections)." line rejections; {$unmatched} return lines not matched");

        return self::SUCCESS;
    }
}
