<?php

namespace Modules\Purchase\Console;

use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\LookupValue;
use Modules\Core\Services\LookupService;

/**
 * Loads the old purchase data from CSV exports (old column names in row 1), a folder with
 * VendorMaster, Vendorotherdetails, VendorBankMaster, VendorContactMaster, Vendorscope,
 * Pur_SupplierMOV, VenInvPartMaster, POMaster, POPartDetails, PONotes, Pur_POApprovalStatus, POMpartdirect (raw material of direct P parts).
 * Records are matched by supplier code / PO number, so the folder can be loaded again.
 *
 *   php artisan purchase:import-old D:\exports\purchase --unit=1
 */
class ImportOldPurchase extends Command
{
    protected $signature = 'purchase:import-old {folder} {--unit=1 : unit the purchase orders belong to}';

    protected $description = 'Import old suppliers, supplier prices and purchase orders from CSV exports';

    /** POMaster.POStatus => status here (POStatusT; 4 marks a PO replaced by its amendment). */
    private const PO_STATUS = [0 => 'open', 5 => 'open', 1 => 'closed', 6 => 'closed', 2 => 'cancelled', 4 => 'amended'];

    /** Pur_POApprovalStatus.approvalstatus => approval here. */
    private const APPROVAL = [0 => 'requested', 1 => 'requested', 2 => 'approved', 3 => 'sent'];

    /** @var array<string, array<string, int>> lookup list => lower-case name => id */
    private array $lookupIds = [];

    public function handle(LookupService $lookups): int
    {
        $dir = rtrim($this->argument('folder'), '\\/');
        if (! is_file("{$dir}/VendorMaster.csv")) {
            $this->error("VendorMaster.csv not found in {$dir}.");

            return self::FAILURE;
        }
        $now = now()->toDateTimeString();

        // ---- Suppliers
        $other = $this->keyed($dir, 'Vendorotherdetails', 'vendorcode');
        $bank = $this->keyed($dir, 'VendorBankMaster', 'vendorcode');
        $scope = $this->keyed($dir, 'Vendorscope', 'vendorcode');
        $mov = $this->keyed($dir, 'Pur_SupplierMOV', 'supcode');
        $count = 0;
        foreach ($this->rows("{$dir}/VendorMaster.csv") as $v) {
            $code = trim((string) ($v['vendorcode'] ?? ''));
            if ($code === '') {
                continue;
            }
            $o = $other[$code] ?? [];
            $b = $bank[$code] ?? [];
            $m = $mov[$code] ?? [];
            $gst = $this->gst([$o['exciseduty'] ?? null, $o['servicetax'] ?? null, $o['salestax'] ?? null]);
            $values = [
                'name' => $this->s($v['vencompanyname'] ?? null) ?? $code, 'address' => $this->join([$v['venaddress1'] ?? null, $v['venaddress2'] ?? null]),
                'city' => $this->s($v['vencity'] ?? null), 'state' => $this->s($v['venstate'] ?? null), 'country' => $this->s($v['vencountry'] ?? null), 'pincode' => $this->s($v['venpincode'] ?? null, 10),
                'phone' => $this->s($v['venphone1'] ?? null, 40), 'mobile' => $this->s($v['venphone2'] ?? null, 40), 'email' => $this->s($v['venemail'] ?? null, 150), 'website' => $this->s($v['venwebsite'] ?? null, 150),
                'classification' => $this->b($v['critical'] ?? null) ? 'critical' : ($this->b($v['noncritical'] ?? null) ? 'non_critical' : 'general'),
                'status' => match ((int) ($v['venactivestatus'] ?? 0)) {
                    0 => 'active', 1 => 'holiday', default => 'blocked'
                },
                'is_approved' => $this->b($v['approvedsupplier'] ?? null), 'is_inactive' => $this->b($v['inactivesupplier'] ?? null),
                'min_order_value' => $this->n($m['minordervalue'] ?? null), 'last_audit_date' => $this->d($m['lastauditdate'] ?? null),
                'end_user_details_required' => false, 'scope' => $this->s($scope[$code]['vendorscope'] ?? null, 255),
                'gst_no' => $this->s($v['vendorgst'] ?? null, 20), 'pan_no' => $this->s($v['venpanno'] ?? null, 12), 'cin_no' => $this->s($v['ventin'] ?? null, 25),
                'hsn_code' => $this->s($v['commoditycode'] ?? null, 20),
                'price_basis_id' => $this->lookup('price_basis', $o['pricebasis'] ?? null), 'payment_terms_id' => $this->lookup('payment_terms', $o['paymentterms'] ?? null),
                'insurance_id' => $this->lookup('misc_expense', $o['insurance'] ?? null), 'freight_id' => $this->lookup('misc_expense', $o['frieght'] ?? null),
                'packing_id' => $this->lookup('misc_expense', $o['packforward'] ?? null), 'freight_forwarder' => $this->s($o['frieghtforward'] ?? null, 60),
                'despatch_instruction' => $this->s($o['despatchinst'] ?? null, 150), 'special_instruction' => $this->s($o['specialinst'] ?? null, 150),
                'place_of_delivery' => $this->s($o['placeofdelivery'] ?? null, 60), 'cgst' => $gst['cgst'], 'sgst' => $gst['sgst'], 'igst' => $gst['igst'],
                'bank_name' => $this->s($b['bankname'] ?? null, 100), 'account_no' => $this->s($b['accode'] ?? null, 40), 'account_type' => $this->s($b['actype'] ?? null, 30),
                'ifsc_code' => $this->s($b['ifsccode'] ?? null, 20), 'swift_code' => $this->s($b['swiftcode'] ?? null, 20), 'bank_address' => $this->s($b['bankaddress'] ?? null, 255),
                'created_by_code' => $this->s($v['vencreatedby'] ?? null, 20),
                'extra' => json_encode(['VendorMaster' => array_filter(array_intersect_key($v, array_flip(['vendorid', 'vendate', 'vencategory', 'approvalmethod', 'inactivereasons',
                    'rmsupplier', 'approvedby', 'approvaeddate', 'reevaluationdate', 'appregisterdate', 'appremovaldate', 'isovaliddate', 'regularstatus'])), fn ($x) => $x !== '' && $x !== null)]),
                'updated_at' => $now,
            ];
            DB::table('pur_suppliers')->updateOrInsert(['code' => $code], $values + (DB::table('pur_suppliers')->where('code', $code)->exists() ? [] : ['created_at' => $now]));
            $count++;
        }
        $supplierIds = DB::table('pur_suppliers')->pluck('id', 'code');
        $this->info("Suppliers: {$count}");

        // ---- Contacts (replaced per supplier)
        $contacts = [];
        foreach ($this->rows("{$dir}/VendorContactMaster.csv") as $c) {
            $id = $supplierIds[trim((string) ($c['vendorcode'] ?? ''))] ?? null;
            if ($id !== null && ($name = $this->s($c['vencntname'] ?? null, 100)) !== null) {
                $contacts[$id][] = ['supplier_id' => $id, 'name' => $name, 'designation' => $this->s($c['vencntdesg'] ?? null, 100), 'mobile' => $this->s($c['vencntmobile'] ?? null, 40),
                    'email' => $this->s($c['vencntemail'] ?? null, 150), 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('pur_supplier_contacts')->whereIn('supplier_id', array_keys($contacts))->delete();
        foreach (array_chunk(array_merge(...array_values($contacts ?: [[]])), 500) as $chunk) {
            DB::table('pur_supplier_contacts')->insert($chunk);
        }
        $this->info('Contacts: '.array_sum(array_map('count', $contacts)));

        // ---- Supplier prices (VenInvPartMaster)
        $prices = [];
        $ranks = [];
        $skipped = 0;
        foreach ($this->rows("{$dir}/VenInvPartMaster.csv") as $p) {
            $id = $supplierIds[trim((string) ($p['vendorcode'] ?? ''))] ?? null;
            $part = $this->s($p['partnum'] ?? null, 60);
            if ($id === null || $part === null) {
                $skipped++;

                continue;
            }
            // The old table can hold the same supplier and part more than once: keep the latest effective date, then the newest row
            $rank = ($this->d($p['wefdate'] ?? null) ?? '0000-00-00').'|'.str_pad((string) (int) ($p['id'] ?? 0), 10, '0', STR_PAD_LEFT);
            if (isset($ranks["{$id}|{$part}"]) && $ranks["{$id}|{$part}"] > $rank) {
                continue;
            }
            $ranks["{$id}|{$part}"] = $rank;
            $prices["{$id}|{$part}"] = ['supplier_id' => $id, 'part_number' => $part, 'unit_price' => $this->n($p['venprice'] ?? null) ?? 0, 'mc_price' => $this->n($p['mcprice'] ?? null),
                'hss_price' => $this->n($p['hssprice'] ?? null), 'rate_per_kg' => $this->n($p['rateperkg'] ?? null), 'weight' => $this->n($p['weight'] ?? null),
                'currency_id' => $this->currency($lookups, $p['currencytype'] ?? 'INR'), 'pattern_no' => $this->s($p['pattern'] ?? null, 40),
                'lead_time_days' => $this->i($p['deliveryleadtime'] ?? null), 'pouring_lead_days' => $this->i($p['pouringleadtime'] ?? null),
                'transit_lead_days' => $this->i($p['trasitleadtime'] ?? null), 'effective_from' => $this->d($p['wefdate'] ?? null), 'quote_ref' => $this->s($p['quoteref'] ?? null, 50),
                'quote_date' => $this->d($p['quotedate'] ?? null), 'valid_till' => $this->d($p['quotevalidtill'] ?? null), 'updated_by_code' => $this->s($p['lupdempcode'] ?? null, 20),
                'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk(array_values($prices), 500) as $chunk) {
            DB::table('pur_supplier_prices')->upsert($chunk, ['supplier_id', 'part_number'], array_diff(array_keys($chunk[0]), ['supplier_id', 'part_number', 'created_at']));
        }
        $this->info('Supplier prices: '.count($prices).($skipped ? " ({$skipped} without a known supplier or part number skipped)" : ''));

        // ---- Purchase orders
        $notes = [];
        foreach ($this->rows("{$dir}/PONotes.csv") as $n) {
            $notes[trim((string) ($n['ponum'] ?? ''))][] = trim((string) $n['ponotes'] ?? null);
        }
        $approval = $this->keyed($dir, 'Pur_POApprovalStatus', 'ponum');
        $users = DB::table('users')->whereNotNull('empcode')->pluck('id', 'empcode');
        $orders = 0;
        $problems = [];
        $orderIds = [];
        foreach ($this->rows("{$dir}/POMaster.csv") as $po) {
            $no = trim((string) ($po['ponum'] ?? ''));
            $supplierId = $supplierIds[trim((string) ($po['vendorcode'] ?? ''))] ?? null;
            if ($no === '' || $supplierId === null) {
                $problems[] = 'PO '.$no.': supplier '.($po['vendorcode'] ?? '').' not found, skipped.';

                continue;
            }
            $a = $approval[$no] ?? [];
            $gst = $this->gst([$po['exciseduty'] ?? null, $po['servicetax'] ?? null, $po['salestax'] ?? null]);
            [$base, $amendment] = str_contains($no, '-') ? [strstr($no, '-', true), (int) substr(strrchr($no, '-'), 1)] : [$no, 0];
            $approvedBy = $this->s($a['approvedby'] ?? null);
            $values = [
                'unit' => (int) $this->option('unit'), 'base_no' => $base, 'amendment_no' => $amendment, 'amended_on' => $amendment > 0 ? $this->d($po['poamenddate'] ?? null) : null, 'po_date' => $this->d($po['podate'] ?? null) ?? now()->toDateString(),
                'po_type' => (int) ($po['potype'] ?? 0), 'po_for' => config('fcc_purchase.po_for_codes')[(int) ($po['pooptioncode'] ?? 0)] ?? 'components', 'nature_of_purchase' => $this->s($po['natureofpurchasecode'] ?? null, 40), 'supplier_id' => $supplierId,
                'quote_ref' => $this->s($po['venquoteref'] ?? null, 50) ?? '-', 'quote_date' => $this->d($po['venquotedate'] ?? null),
                'currency_id' => $this->currency($lookups, $po['pocurrency'] ?? 'INR'),
                'ship_company' => $this->s($po['shiptocmpname'] ?? null, 100) ?? '', 'ship_address1' => $this->s($po['shiptoadd1'] ?? null, 120) ?? '', 'ship_address2' => $this->s($po['shiptoadd2'] ?? null, 120) ?? '',
                'ship_city' => $this->s($po['shiptocity'] ?? null, 50) ?? '', 'ship_state' => $this->s($po['shiptostate'] ?? null, 50) ?? '', 'ship_pincode' => $this->s($po['shiptopincode'] ?? null, 10) ?? '',
                'ship_country' => $this->s($po['shipttocountry'] ?? null, 40) ?? '',
                'price_basis_id' => $this->lookup('price_basis', $po['pricebasis'] ?? null), 'price_basis_location' => $this->s($po['pricebasislocation'] ?? null, 40),
                'payment_terms_id' => $this->lookup('payment_terms', $po['paymentterms'] ?? null), 'insurance_id' => $this->lookup('misc_expense', $po['insurance'] ?? null),
                'freight_id' => $this->lookup('misc_expense', $po['frieght'] ?? null), 'freight_value' => $this->n($po['freightvalue'] ?? null),
                'packing_id' => $this->lookup('misc_expense', $po['packforward'] ?? null), 'packing_value' => $this->n($po['packforwardvalue'] ?? null),
                'freight_forwarder' => $this->s($po['frieghtforward'] ?? null, 60), 'despatch_instruction' => $this->s($po['despatchinst'] ?? null, 150),
                'special_instruction' => $this->s($po['specialinst'] ?? null, 150), 'place_of_delivery' => $this->s($po['placeofdelivery'] ?? null, 60),
                'test_certificate' => $this->s($a['testcertificate'] ?? null, 60), 'cgst' => $gst['cgst'] ?? 0, 'sgst' => $gst['sgst'] ?? 0, 'igst' => $gst['igst'] ?? 0,
                'notes' => isset($notes[$no]) ? implode("\n", $notes[$no]) : null,
                'development' => $this->b($po['development'] ?? null), 'sample_order' => $this->b($po['sample_order'] ?? null),
                'new_product_development' => $this->b($po['newproductdevelopment'] ?? null), 'premium_po' => $this->b($po['premiumpo'] ?? null),
                'total_value' => $this->n($po['pototal'] ?? null) ?? 0,
                'status' => self::PO_STATUS[(int) ($po['postatus'] ?? 0)] ?? 'open',
                'approval_status' => self::APPROVAL[(int) ($a['approvalstatus'] ?? 1)] ?? 'requested',
                'created_by_code' => $this->s($po['poempcode'] ?? null, 20), 'created_by' => $users[trim((string) $po['poempcode'] ?? null)] ?? null,
                'approved_by' => $approvedBy !== null ? ($users[$approvedBy] ?? null) : null, 'approved_by_code' => $approvedBy !== null && $approvedBy !== '*' ? mb_substr($approvedBy, 0, 20) : null, 'approved_at' => $this->d($a['approveddate'] ?? null, true),
                'sent_at' => $this->d($a['downloadeddate'] ?? null, true),
                'extra' => json_encode(['POMaster' => array_filter(['postatus' => $po['postatus'] ?? null, 'poid' => $po['poid'] ?? null, 'porequestempcode' => $po['porequestempcode'] ?? null,
                    'deliveryterms' => $po['deliveryterms'] ?? null, 'approvedby' => $approvedBy, 'downloadedby' => $a['downloadedby'] ?? null], fn ($x) => $x !== '' && $x !== null)]),
                'updated_at' => $now,
            ];
            $existing = DB::table('pur_orders')->where('po_no', $no)->value('id');
            if ($existing) {
                DB::table('pur_orders')->where('id', $existing)->update($values);
                $orderIds[$no] = $existing;
            } else {
                $orderIds[$no] = DB::table('pur_orders')->insertGetId($values + ['po_no' => $no, 'created_at' => $now]);
            }
            $orders++;
        }
        $this->info("Purchase orders: {$orders}");

        // ---- Lines (replaced per PO)
        $rawMaterials = [];
        foreach ($this->rows("{$dir}/POMpartdirect.csv") as $rm) {
            if (($part = $this->s($rm['rmpartnum'] ?? null, 60)) !== null) {
                $rawMaterials[trim((string) $rm['ponum']).'|'.(int) ($rm['partsno'] ?? 0)][] = $part;
            }
        }
        $lines = [];
        foreach ($this->rows("{$dir}/POPartDetails.csv") as $l) {
            $orderId = $orderIds[trim((string) ($l['ponum'] ?? ''))] ?? null;
            if ($orderId === null) {
                continue;
            }
            $qty = $this->n($l['partqty'] ?? null) ?? 0;
            $lines[$orderId][] = ['order_id' => $orderId, 'line_no' => $this->i($l['partsno'] ?? null) ?? count($lines[$orderId] ?? []) + 1, 'part_number' => $this->s($l['partnum'] ?? null, 60) ?? '',
                'qty' => $qty, 'unit_value' => $this->n($l['partunitvalue'] ?? null) ?? 0, 'total_value' => $this->n($l['parttotvalue'] ?? null) ?? 0,
                'due_date' => $this->d($l['partduedate'] ?? null) ?? now()->toDateString(), 'received_qty' => max(0, $qty - ($this->n($l['partbalqty'] ?? null) ?? $qty)),
                'supplier_date' => $this->d($l['posupplierdate'] ?? null), 'oa_no' => $this->s($l['oanumber'] ?? null, 20), 'oa_date' => $this->d($l['oadate'] ?? null),
                'weight' => ($w = $this->n($l['weight'] ?? null)) > 0 ? $w : null, 'rate_per_kg' => ($r = $this->n($l['rateperkg'] ?? null)) > 0 ? $r : null,
                'rm_part_numbers' => ($rm = $rawMaterials[trim((string) $l['ponum']).'|'.(int) ($l['partsno'] ?? 0)] ?? null) ? json_encode(array_values(array_unique($rm))) : null,
                'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('pur_order_lines')->whereIn('order_id', array_keys($lines))->delete();
        foreach (array_chunk(array_merge(...array_values($lines ?: [[]])), 500) as $chunk) {
            DB::table('pur_order_lines')->insert($chunk);
        }
        $descriptions = DB::table('bom_part_numbers')->pluck('description', 'part_number');
        foreach (DB::table('pur_order_lines')->whereNull('description')->get(['id', 'part_number']) as $line) {
            if (isset($descriptions[$line->part_number])) {
                DB::table('pur_order_lines')->where('id', $line->id)->update(['description' => mb_substr((string) $descriptions[$line->part_number], 0, 255)]);
            }
        }
        $this->info('PO lines: '.array_sum(array_map('count', $lines)));
        DB::table('pur_orders')->whereIn('id', DB::table('pur_order_lines')->whereNotNull('rm_part_numbers')->select('order_id'))->update(['direct_p_part' => true]);
        foreach ($problems as $p) {
            $this->warn($p);
        }
        foreach (['price_basis', 'payment_terms', 'misc_expense', 'currency'] as $list) {
            $lookups->forget($list);
        }

        return self::SUCCESS;
    }

    /** GST rates from the old free-text tax columns ("CGST @ 9%", "IGST @ 18%"). */
    protected function gst(array $texts): array
    {
        $rates = ['cgst' => null, 'sgst' => null, 'igst' => null];
        foreach ($texts as $text) {
            if ($text !== null && preg_match('/\b(CGST|SGST|IGST)\b[^0-9]*([0-9]+(?:\.[0-9]+)?)/i', $text, $m)) {
                $rates[strtolower($m[1])] = (float) $m[2];
            }
        }

        return $rates;
    }

    /** Id of a lookup value by its name (case-insensitive); a value the list does not have yet is added. */
    protected function lookup(string $list, ?string $name): ?int
    {
        $name = $this->s($name, 255);
        if ($name === null || in_array(strtolower($name), ['not applicable', 'na', 'n/a', '-'], true) && $list !== 'misc_expense') {
            return null;
        }
        $this->lookupIds[$list] ??= LookupValue::where('list', $list)->get(['legacy_id', 'name'])->mapWithKeys(fn ($v) => [strtolower(trim($v->name)) => $v->legacy_id])->all();
        $key = strtolower($name);
        if (! isset($this->lookupIds[$list][$key])) {
            $id = (int) LookupValue::where('list', $list)->max('legacy_id') + 1;
            LookupValue::create(['list' => $list, 'legacy_id' => $id, 'name' => $name]);
            $this->lookupIds[$list][$key] = $id;
        }

        return $this->lookupIds[$list][$key];
    }

    /** Currency id from the old text (INR, US$, EURO, AUD ...); a currency the list does not have yet is added. */
    protected function currency(LookupService $lookups, ?string $text): int
    {
        $code = strtoupper(trim((string) $text));
        $code = ['US$' => 'USD', '$' => 'USD', 'EURO' => 'EUR', 'RS' => 'INR', '' => 'INR'][$code] ?? $code;
        $this->lookupIds['currency'] ??= LookupValue::where('list', 'currency')->get(['legacy_id', 'meta'])->mapWithKeys(fn ($v) => [strtoupper((string) ($v->meta['code'] ?? '')) => $v->legacy_id])->all();
        if (! isset($this->lookupIds['currency'][$code])) {
            $id = (int) LookupValue::where('list', 'currency')->max('legacy_id') + 1;
            LookupValue::create(['list' => 'currency', 'legacy_id' => $id, 'name' => $code, 'meta' => ['code' => $code]]);
            $this->lookupIds['currency'][$code] = $id;
        }

        return $this->lookupIds['currency'][$code];
    }

    /** @return array<string, array<string, ?string>> */
    protected function keyed(string $dir, string $table, string $key): array
    {
        $out = [];
        if (is_file("{$dir}/{$table}.csv")) {
            foreach ($this->rows("{$dir}/{$table}.csv") as $row) {
                $out[trim((string) $row[$key])] = $row;
            }
        }

        return $out;
    }

    /** CSV rows as lower-case column => value. */
    protected function rows(string $path): Generator
    {
        if (! is_file($path)) {
            return;
        }
        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))), fgetcsv($handle, null, ',', '"', ''));
        while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
            yield array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), null));
        }
        fclose($handle);
    }

    protected function s(?string $v, int $max = 255): ?string
    {
        $v = trim((string) $v);

        return $v === '' || strtoupper($v) === 'NULL' ? null : mb_substr($v, 0, $max);
    }

    protected function join(array $parts): ?string
    {
        return $this->s(implode(' ', array_filter(array_map(fn ($p) => trim((string) $p), $parts))));
    }

    protected function n(?string $v): ?string
    {
        return is_numeric(trim((string) $v)) ? trim((string) $v) : null;
    }

    protected function i(?string $v): ?int
    {
        return is_numeric(trim((string) $v)) ? (int) $v : null;
    }

    protected function b(?string $v): bool
    {
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes'], true);
    }

    protected function d(?string $v, bool $time = false): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || str_starts_with($v, '1900-01-01')) {
            return null;
        }
        try {
            $date = Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }

        return $time ? $date->toDateTimeString() : $date->toDateString();
    }
}
