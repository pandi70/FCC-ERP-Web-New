<?php

namespace Modules\Sales\Services;

use Illuminate\Validation\ValidationException;
use Modules\Core\Services\LookupService;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Support\Money;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * "Price verification" sheet of the contract review (Commercial & shipping > Pricing),
 * as in the desktop CRandOrderEntry: buttonPriceUpload / ReadContentofExcel /
 * ValidationPriceSheetUpload and CRandOrderAckDAL.CRDraftReleasePriceVerificationSaveModFunction.
 *
 * Sheet "Price verification", headers in row 1, one row per serial number from row 2.
 * Percentages are entered as fractions (1 = 100 %, 0.18 = 18 %) and stored x 100.
 */
class PriceSheetService
{
    public const SHEET = 'Price verification';

    /** Column headers of the desktop template (priceVerifySheet), in order. */
    public const HEADERS = [
        'Serial Number', 'TagNo / PartNo', 'PO Item No', 'Valve Model / Spare Description', 'Size', 'Rating', 'MOC', 'Actuator',
        'Ship To', 'Mode of Shipment', 'Valve with Spares', 'LP Total', 'LP Factor(%)', 'Discount LP(%)', 'Mark-up Cost B/O',
        'Mark-up % B/O', 'Mark-up Cost Manuf', 'Mark-up % Manuf', 'Cost of Sales', 'Agency Commission(%)',
        'Unit Price W/O Agencycomm', 'Unit Price Ex-works Unpacked', 'Exp Gross Margin(%)', 'Currency', 'Exchange Factor',
        'PO Unit Price', 'PO Qty', 'PO Total Price', 'WONum',
    ];

    /** Sheet column => line field, and whether the sheet holds it as a fraction. */
    private const FIELDS = [
        'PO Item No' => ['po_sl_no', false], 'Ship To' => ['ship_to_code', false], 'Mode of Shipment' => ['despatch_mode', false],
        'LP Total' => ['lp_total', false], 'LP Factor(%)' => ['lp_factor', true], 'Discount LP(%)' => ['discount_from_lp', true],
        'Mark-up Cost B/O' => ['markup_cost_bo', false], 'Mark-up % B/O' => ['markup_bo_pct', true],
        'Mark-up Cost Manuf' => ['markup_cost_mfg', false], 'Mark-up % Manuf' => ['markup_mfg_pct', true],
        'Agency Commission(%)' => ['agency_commission_pct', true], 'Unit Price Ex-works Unpacked' => ['exworks_unpacked', false],
        'PO Unit Price' => ['unit_price', false],
    ];

    public function __construct(private LookupService $lookups) {}

    /**
     * Derived values exactly as the desktop upload computed them.
     *   Cost of sales             = round(LP total x LP factor + mark-up cost B/O + mark-up cost manuf)
     *   Unit price W/O agency     = round((1 - agency commission) x exchange factor x PO unit price)
     *   Expected gross margin (%) = round((1 - cost of sales / unit price W/O agency) x 100)
     * Percent inputs here are the stored values (x 100).
     *
     * @param  array<string, mixed>  $line
     * @return array{cost_of_sales: ?string, unit_price_no_agency: ?string, gross_margin: ?string}
     */
    public static function derived(array $line, string $exchangeFactor): array
    {
        $n = fn ($v) => is_numeric($v) ? (string) $v : null;
        $lpTotal = $n($line['lp_total'] ?? null);
        $lpFactor = $n($line['lp_factor'] ?? null);
        $bo = $n($line['markup_cost_bo'] ?? null);
        $mfg = $n($line['markup_cost_mfg'] ?? null);

        $cost = null;
        if ($bo !== null || $mfg !== null || ($lpTotal !== null && $lpFactor !== null)) {
            $first = $lpTotal !== null && $lpFactor !== null ? bcmul($lpTotal, bcdiv($lpFactor, '100', 6), 6) : '0';
            $cost = Money::round(bcadd($first, bcadd($bo ?? '0', $mfg ?? '0', 6), 6), 0);
        }

        $unit = $n($line['unit_price'] ?? null);
        $agency = $n($line['agency_commission_pct'] ?? null) ?? '0';
        $noAgency = $unit === null ? null
            : Money::round(bcmul(bcmul(bcsub('1', bcdiv($agency, '100', 6), 6), $exchangeFactor, 6), $unit, 6), 0);

        $margin = $cost !== null && $noAgency !== null && bccomp($noAgency, '0', 6) !== 0
            ? Money::round(bcmul(bcsub('1', bcdiv($cost, $noAgency, 8), 8), '100', 6), 0)
            : null;

        return ['cost_of_sales' => $cost, 'unit_price_no_agency' => $noAgency, 'gross_margin' => $margin];
    }

    /**
     * Read the sheet and return the values per serial number (line id => fields).
     *
     * @return array<int, array<string, mixed>>
     */
    public function read(WorkOrder $wo, string $path): array
    {
        try {
            $book = IOFactory::load($path);
        } catch (Throwable) {
            throw ValidationException::withMessages(['price' => 'The file could not be read as an Excel workbook.']);
        }
        $sheet = $book->getSheetByName(self::SHEET);
        if ($sheet === null) {
            throw ValidationException::withMessages(['price' => 'The workbook needs a sheet named "'.self::SHEET.'".']);
        }

        // Columns by header name (row 1)
        $cols = [];
        $last = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($c = 1; $c <= $last; $c++) {
            $name = trim((string) $this->value($sheet->getCell([$c, 1])));
            if ($name !== '') {
                $cols[strtolower($name)] = $c;
            }
        }
        foreach (['Serial Number', 'PO Unit Price'] as $required) {
            if (! isset($cols[strtolower($required)])) {
                throw ValidationException::withMessages(['price' => "Column \"{$required}\" not found in row 1."]);
            }
        }
        $cell = fn (string $header, int $row) => isset($cols[strtolower($header)]) ? $this->value($sheet->getCell([$cols[strtolower($header)], $row])) : null;

        $lines = $wo->lines()->get()->keyBy('serial_no');
        $errors = [];
        $result = [];
        $agency = null;

        for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
            $serial = trim((string) $cell('Serial Number', $row));
            if ($serial === '') {
                break;
            }
            $label = "Row {$row} ({$serial})";
            $line = $lines[$serial] ?? null;
            if ($line === null) {
                $errors[] = "{$label}: serial number does not exist. Upload the Valve_Spec (BOM) sheet first.";

                continue;
            }
            $woNo = trim((string) $cell('WONum', $row));
            if ($woNo !== '' && $woNo !== $wo->wo_no) {
                $errors[] = "{$label}: WONum is {$woNo}, expected {$wo->wo_no}.";

                continue;
            }

            $values = [];
            foreach (self::FIELDS as $header => [$field, $fraction]) {
                $v = $cell($header, $row);
                if ($v === null || $v === '') {
                    $values[$field] = null;

                    continue;
                }
                if (in_array($field, ['po_sl_no', 'ship_to_code', 'despatch_mode'], true)) {
                    $values[$field] = mb_substr(trim((string) $v), 0, $field === 'despatch_mode' ? 15 : 20);

                    continue;
                }
                if (! is_numeric($v)) {
                    $errors[] = "{$label}: \"{$header}\" must be a number (found \"{$v}\").";

                    continue;
                }
                $values[$field] = $fraction ? bcmul((string) $v, '100', 4) : (string) $v;
            }
            if ($values['unit_price'] === null) {
                $errors[] = "{$label}: PO Unit Price is required.";
            }
            if ($values['ship_to_code'] !== null) {
                $values['ship_to_code'] = strtoupper($values['ship_to_code']);
                if (! in_array($values['ship_to_code'], ['A', 'B', 'C', 'D'], true)) {
                    $errors[] = "{$label}: Ship To must be A, B, C or D.";
                }
            }
            $values['valve_with_spares'] = in_array(strtolower(trim((string) $cell('Valve with Spares', $row))), ['yes', 'y', '1', 'true'], true);
            foreach (['exworks_unpacked'] as $f) {
                if ($values[$f] !== null) {
                    $values[$f] = Money::round($values[$f], 0); // desktop rounds the ex-works price
                }
            }
            if ($values['unit_price'] !== null) {
                $values['unit_price'] = Money::round($values['unit_price']);
            }

            // "Agency Commission should be same for all the serial numbers"
            $rowAgency = $values['agency_commission_pct'] ?? '0';
            if ($agency !== null && bccomp($agency, $rowAgency, 4) !== 0) {
                $errors[] = "{$label}: agency commission must be the same for all serial numbers.";
            }
            $agency ??= $rowAgency;

            $qty = $cell('PO Qty', $row);
            if (is_numeric($qty) && bccomp((string) $qty, (string) $line->quantity, 2) !== 0) {
                $errors[] = "{$label}: PO Qty {$qty} differs from the serial number quantity {$line->quantity}.";
            }

            $values['exp_gross_margin'] = self::derived($values, (string) $wo->exchange_factor)['gross_margin'];
            $result[$line->id] = $values;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['price' => $errors]);
        }
        if ($result === []) {
            throw ValidationException::withMessages(['price' => 'No price rows found (data starts at row 2, column "Serial Number").']);
        }

        return $result;
    }

    /** Template with the order's serial numbers filled in (desktop linkLabelPriceTemplate). */
    public function template(WorkOrder $wo): Spreadsheet
    {
        $wo->loadMissing('lines');
        $currency = $this->lookups->metaField('currency', 'code')[$wo->currency_id] ?? '';
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle(self::SHEET);
        $sheet->fromArray(self::HEADERS, null, 'A1');
        $sheet->getStyle('A1:AC1')->getFont()->setBold(true);

        $pct = fn ($v) => $v === null ? null : (float) bcdiv((string) $v, '100', 6);
        $r = 2;
        foreach ($wo->lines as $line) {
            $spec = $line->spec ?? [];
            $sheet->fromArray([
                $line->serial_no, $line->tag_no ?? $line->part_no, $line->po_sl_no,
                $line->kind === 'valve' ? $line->model : $line->description, $line->valve_size ? $line->valve_size.'"' : null, $line->rating,
                $line->body_material, $spec['ACTUATOR TYPE'] ?? null, $line->ship_to_code, $line->despatch_mode, $line->valve_with_spares ? 'Yes' : 'No',
                $line->lp_total, $pct($line->lp_factor), $pct($line->discount_from_lp), $line->markup_cost_bo, $pct($line->markup_bo_pct),
                $line->markup_cost_mfg, $pct($line->markup_mfg_pct), null, $pct($line->agency_commission_pct), null, $line->exworks_unpacked,
                null, $currency, (float) $wo->exchange_factor, (float) $line->unit_price ?: null, (float) $line->quantity, null, $wo->wo_no,
            ], null, 'A'.$r);
            // Calculated columns, same formulas as the desktop upload
            $sheet->setCellValue("S{$r}", "=ROUND(L{$r}*M{$r}+O{$r}+Q{$r},0)");
            $sheet->setCellValue("U{$r}", "=ROUND((1-T{$r})*Y{$r}*Z{$r},0)");
            $sheet->setCellValue("W{$r}", "=IFERROR(ROUND((1-S{$r}/U{$r})*100,0),\"\")");
            $sheet->setCellValue("AB{$r}", "=AA{$r}*Z{$r}");
            $r++;
        }
        foreach (range(1, count(self::HEADERS)) as $i) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->freezePane('B2');

        return $book;
    }

    public function templateResponse(WorkOrder $wo): StreamedResponse
    {
        $book = $this->template($wo);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, "Price verification-{$wo->wo_no}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Formula cells give their result, as Excel shows them. */
    private function value(Cell $cell): mixed
    {
        $value = $cell->isFormula() ? $cell->getCalculatedValue() : $cell->getValue();

        return $value instanceof RichText ? $value->getPlainText() : $value;
    }
}
