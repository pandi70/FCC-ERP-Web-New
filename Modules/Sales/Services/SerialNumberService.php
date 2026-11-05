<?php

namespace Modules\Sales\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\WorkOrder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Serial number generation for a work order (CR Rev 4.4, 2.4 CreateSerialNumberfromSpecN).
 *
 *   valve : WO number part - sheet no (3) - unit (3)   one serial per valve, e.g. 260101-001-001
 *           (WO number without the WO type code, as in the Valve_Spec sheet / specsheetvalues)
 *   spare : full WO number - sheet no (3)              one serial per spare line, e.g. 260101EX-005
 *
 * Generating again with the same sheet numbers updates those serials. Valve and
 * spare quantities must equal the order acknowledgement.
 */
class SerialNumberService
{
    public const VALVE_SHEET = 'BOM';

    public const SPARE_SHEET = 'SPARE';

    public const HEADER_ROW = 7;

    public const FIRST_DATA_ROW = 8;

    /** Spare sheet columns (no model file yet; same layout rules as BOM). */
    public const SPARE_HEADERS = ['Sheet', 'Item No', 'Part Number', 'Description', 'Qty', 'UOM', 'Work Order No'];

    /** Valve sheet header => line field. All other columns are kept in the line's spec. */
    private const VALVE_FIELDS = [
        'sheet' => 'item_no', 'item no' => 'po_sl_no', 'tag number' => 'tag_no', 'qty' => 'quantity',
        'valve model no' => 'model', 'size' => 'valve_size', 'class' => 'rating', 'spec rev' => 'spec_rev',
        'body material' => 'body_material', 'trim material/disc material' => 'trim_material',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $items  item_no (sheet no), kind (valve|spare|service), quantity and any of:
     *                                                   tag_no, part_no, description, valve_size, rating, model, body_material,
     *                                                   trim_material, uom, unit_price, discount_pct, requested_delivery_date,
     *                                                   po_sl_no, spec_rev, spec. Fields not given keep their stored value.
     * @return array{created: int, updated: int, removed: int}
     */
    public function generate(WorkOrder $wo, array $items): array
    {
        $this->validateItems($wo, $items);

        return DB::transaction(function () use ($wo, $items) {
            $created = $updated = 0;
            $keep = [];

            foreach ($items as $item) {
                $sheetNo = (int) $item['item_no'];
                $values = array_intersect_key($item, array_flip([
                    'tag_no', 'part_no', 'description', 'valve_size', 'rating', 'model', 'body_material', 'trim_material',
                    'uom', 'unit_price', 'discount_pct', 'requested_delivery_date', 'po_sl_no', 'spec_rev', 'spec',
                ]));

                $units = $item['kind'] === 'valve' ? range(1, (int) $item['quantity']) : [null];
                foreach ($units as $unitNo) {
                    $line = $wo->lines()->where('serial_no', $this->serial($wo, $item['kind'], $sheetNo, $unitNo))->first();
                    $values['quantity'] = $unitNo !== null ? 1 : $item['quantity'];

                    if ($line !== null) {
                        $line->fill($values);
                        $line->kind = $item['kind'];
                        $line->save();
                        $updated++;
                    } else {
                        $line = $wo->lines()->make($values + ['uom' => 'NOS', 'unit_price' => 0, 'discount_pct' => 0]);
                        $line->item_no = $sheetNo;
                        $line->unit_no = $unitNo;
                        $line->serial_no = $this->serial($wo, $item['kind'], $sheetNo, $unitNo);
                        $line->kind = $item['kind'];
                        $line->save();
                        $created++;
                    }
                    $keep[] = $line->id;
                }
            }

            $obsolete = $wo->lines()->whereNotIn('id', $keep);
            if ((clone $obsolete)->whereNotNull('rel_cr_issue')->exists()) {
                throw ValidationException::withMessages(['items' => 'Released serial numbers cannot be removed: '
                    .(clone $obsolete)->whereNotNull('rel_cr_issue')->pluck('serial_no')->join(', ')]);
            }
            $removed = (clone $obsolete)->count();
            $obsolete->delete();

            return compact('created', 'updated', 'removed');
        });
    }

    public function serial(WorkOrder $wo, string $kind, int $sheetNo, ?int $unitNo): string
    {
        $sheet = str_pad((string) $sheetNo, 3, '0', STR_PAD_LEFT);

        return $kind === 'valve'
            ? $wo->serialBase().'-'.$sheet.'-'.str_pad((string) $unitNo, 3, '0', STR_PAD_LEFT)
            : $wo->wo_no.'-'.$sheet;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function validateItems(WorkOrder $wo, array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Enter at least one line item.']);
        }

        $errors = [];
        $seen = [];
        $valveQty = 0;
        $spareQty = 0;
        foreach ($items as $i => $item) {
            $row = $item['_row'] ?? 'Row '.($i + 1);
            $sheetNo = (int) ($item['item_no'] ?? 0);
            if ($sheetNo < 1 || $sheetNo > 999) {
                $errors[] = "{$row}: sheet number must be 1-999.";
            } elseif (isset($seen[$sheetNo])) {
                $errors[] = "{$row}: sheet number {$sheetNo} is used twice.";
            }
            $seen[$sheetNo] = true;
            if (! in_array($item['kind'] ?? '', ['valve', 'spare', 'service'], true)) {
                $errors[] = "{$row}: type must be valve, spare or service.";
            }
            if (array_key_exists('description', $item) && trim((string) $item['description']) === '') {
                $errors[] = "{$row}: description is required.";
            }
            $qty = $item['quantity'] ?? 0;
            if (! is_numeric($qty) || $qty <= 0) {
                $errors[] = "{$row}: quantity must be more than 0.";
            } elseif (($item['kind'] ?? '') === 'valve') {
                if ((int) $qty != $qty || $qty > 999) {
                    $errors[] = "{$row}: valve quantity must be a whole number up to 999.";
                }
                $valveQty += (int) $qty;
            } else {
                $spareQty += (int) ceil((float) $qty);
            }
        }

        // "Verify line item quantity as per OA"
        if ($errors === [] && ($valveQty !== (int) $wo->valve_qty || $spareQty !== (int) $wo->spare_qty)) {
            $errors[] = "Quantities do not match the order acknowledgement: the items give {$valveQty} valve(s) and {$spareQty} spare(s), the OA has {$wo->valve_qty} valve(s) and {$wo->spare_qty} spare(s).";
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['items' => $errors]);
        }
    }

    /**
     * Read the Valve_Spec upload workbook (2.4 UploadExcelWithBasicDetails):
     * sheet "BOM" (valves) and optional sheet "SPARE"; column headers in row 7,
     * data from row 8 until column "Sheet" is empty. Every row's "Work Order No"
     * must equal this work order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function readExcel(WorkOrder $wo, string $path): array
    {
        try {
            $book = IOFactory::load($path);
        } catch (Throwable) {
            throw ValidationException::withMessages(['upload' => 'The file could not be read as an Excel workbook.']);
        }

        $valveSheet = $book->getSheetByName(self::VALVE_SHEET);
        $spareSheet = $book->getSheetByName(self::SPARE_SHEET);
        if ($valveSheet === null && $spareSheet === null) {
            throw ValidationException::withMessages(['upload' => 'The workbook needs a sheet named "BOM" (valves) and/or "SPARE" (spares).']);
        }

        $items = [];
        $errors = [];
        $woMatched = false;
        foreach ([[$valveSheet, 'valve'], [$spareSheet, 'spare']] as [$sheet, $kind]) {
            if ($sheet === null) {
                continue;
            }
            foreach ($this->rows($sheet, $errors) as $rowNo => $row) {
                $label = "{$sheet->getTitle()} row {$rowNo}";
                // "Validate the Work Order Number": a row may leave it blank, but none may name another order.
                $woNo = trim((string) ($row['work order no'] ?? ''));
                if ($woNo !== '' && $woNo !== $wo->wo_no) {
                    $errors[] = "{$label}: Work Order No is \"{$woNo}\", expected {$wo->wo_no}.";

                    continue;
                }
                $woMatched = $woMatched || $woNo === $wo->wo_no;
                $items[] = $kind === 'valve' ? $this->valveItem($row, $label) : $this->spareItem($row, $label);
            }
        }
        if ($errors === [] && $items !== [] && ! $woMatched) {
            $errors[] = "No row has Work Order No {$wo->wo_no}. Check that this is the sheet for this order.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['upload' => $errors]);
        }
        if ($items === []) {
            throw ValidationException::withMessages(['upload' => 'No data rows found (data starts at row '.self::FIRST_DATA_ROW.', column "Sheet").']);
        }

        return $items;
    }

    /**
     * Data rows of a sheet as [lower-case header => value], keyed by Excel row number.
     *
     * @param  array<int, string>  $errors
     * @return array<int, array<string, mixed>>
     */
    private function rows(Worksheet $sheet, array &$errors): array
    {
        $headers = [];
        $lastCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($c = 1; $c <= $lastCol; $c++) {
            $name = trim((string) $this->value($sheet->getCell([$c, self::HEADER_ROW])->getValue()));
            if ($name !== '') {
                $headers[$c] = $name;
            }
        }
        $lower = array_map('strtolower', $headers);
        foreach (['sheet', 'qty', 'work order no'] as $required) {
            if (! in_array($required, $lower, true)) {
                $errors[] = "Sheet {$sheet->getTitle()}: column \"{$required}\" not found in row ".self::HEADER_ROW.'.';
            }
        }
        if ($errors !== []) {
            return [];
        }
        $sheetCol = array_search('sheet', $lower, true);

        $rows = [];
        for ($r = self::FIRST_DATA_ROW; $r <= $sheet->getHighestDataRow(); $r++) {
            if (trim((string) $this->value($sheet->getCell([$sheetCol, $r])->getValue())) === '') {
                break;
            }
            $row = ['_headers' => []];
            foreach ($headers as $c => $name) {
                $value = $this->value($sheet->getCell([$c, $r])->getValue());
                $row[strtolower($name)] = is_string($value) ? trim($value) : $value;
                $row['_headers'][$name] = $row[strtolower($name)];
            }
            $rows[$r] = $row;
        }

        return $rows;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function valveItem(array $row, string $label): array
    {
        $item = ['kind' => 'valve', '_row' => $label];
        foreach (self::VALVE_FIELDS as $header => $field) {
            $value = $row[$header] ?? null;
            $item[$field] = $value === null || $value === '' ? null : (string) $value;
        }
        $item['quantity'] = $item['quantity'] ?? 1;

        // Everything else from the row is the valve specification of these serial numbers.
        $item['spec'] = array_filter($row['_headers'], fn ($v, $k) => $v !== null && $v !== ''
            && ! array_key_exists(strtolower($k), self::VALVE_FIELDS) && ! in_array(strtolower($k), ['serial num (s)', 'work order no'], true),
            ARRAY_FILTER_USE_BOTH);

        $size = $item['valve_size'] !== null ? $item['valve_size'].'"' : null;
        $item['description'] = mb_substr(trim(implode(' ', array_filter([
            $row['body style'] ?? null, 'valve', $size, $item['rating'], ($row['actuator type'] ?? null) ? 'with '.$row['actuator type'].' actuator' : null,
        ]))), 0, 150);

        foreach (['tag_no' => 60, 'valve_size' => 10, 'rating' => 20, 'model' => 30, 'body_material' => 100, 'trim_material' => 100, 'po_sl_no' => 20, 'spec_rev' => 10] as $field => $max) {
            if ($item[$field] !== null && mb_strlen($item[$field]) > $max) {
                throw ValidationException::withMessages(['upload' => "{$label}: {$field} is longer than {$max} characters."]);
            }
        }

        return $item;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function spareItem(array $row, string $label): array
    {
        $date = $row['req. delivery'] ?? null;

        return [
            'kind' => 'spare', '_row' => $label,
            'item_no' => $row['sheet'] ?? null,
            'po_sl_no' => isset($row['item no']) ? (string) $row['item no'] : null,
            'part_no' => isset($row['part number']) ? (string) $row['part number'] : null,
            'description' => (string) ($row['description'] ?? ''),
            'quantity' => $row['qty'] ?? null,
            'uom' => ($row['uom'] ?? null) ?: 'NOS',
        ] + ($date !== null && is_numeric($date) ? ['requested_delivery_date' => ExcelDate::excelToDateTimeObject($date)->format('Y-m-d')] : []);
    }

    private function value(mixed $value): mixed
    {
        return $value instanceof RichText ? $value->getPlainText() : $value;
    }

    /** Blank upload workbook in the Valve_Spec layout, with this order's number in the Work Order No column. */
    public function template(WorkOrder $wo): Spreadsheet
    {
        $book = new Spreadsheet;
        $layouts = [self::VALVE_SHEET => config('fcc_sales_valve_sheet'), self::SPARE_SHEET => self::SPARE_HEADERS];
        $first = true;
        foreach ($layouts as $name => $headers) {
            $sheet = $first ? $book->getActiveSheet() : $book->createSheet();
            $first = false;
            $sheet->setTitle($name);
            $sheet->setCellValue('A1', "FCC - {$name} upload for work order {$wo->wo_no}");
            $sheet->setCellValue('A2', $name === self::VALVE_SHEET
                ? "One row per sheet number from row 8. OA valve quantity: {$wo->valve_qty}."
                : "One row per spare from row 8. OA spare quantity: {$wo->spare_qty}.");
            $sheet->fromArray($headers, null, 'A'.self::HEADER_ROW);
            $woCol = Coordinate::stringFromColumnIndex(array_search('Work Order No', $headers, true) + 1);
            $sheet->setCellValue($woCol.self::FIRST_DATA_ROW, $wo->wo_no);
            $lastCol = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->getStyle('A'.self::HEADER_ROW.':'.$lastCol.self::HEADER_ROW)->getFont()->setBold(true);
            $sheet->freezePane('D'.self::FIRST_DATA_ROW);
        }

        return $book;
    }

    public function templateResponse(WorkOrder $wo): StreamedResponse
    {
        $book = $this->template($wo);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, "Valve_Spec-{$wo->wo_no}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
