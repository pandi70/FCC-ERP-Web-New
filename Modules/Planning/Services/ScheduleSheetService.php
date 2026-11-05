<?php

namespace Modules\Planning\Services;

use DateTimeImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Planning\Support\ScheduleCalculator;
use Modules\Sales\Models\WorkOrder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * "Manufacturing Schedule" Excel sheet, as in the desktop crandorderentryplan
 * (buttonExport_Click / READExcel / DatagridMain_Detail): column codes in row 1,
 * one serial number per row from row 4. Days are read from the milestone columns;
 * the date columns are calculated here, except the lot dates and revised dates
 * (MS-4BM, MS-4C, MS-5C, MS-6BM, MS-6C), which a re-upload may carry.
 */
class ScheduleSheetService
{
    public const FIRST_ROW = 4;

    /** Columns given per lot or revised by hand, read when filled. */
    private const GIVEN_DATES = ['MS-4BM Date' => 'ms4bm_date', 'MS-4C Date' => 'ms4c_date', 'MS-5C Date' => 'ms5c_date', 'MS-6BM Date' => 'ms6bm_date', 'MS-6C Date' => 'ms6c_date'];

    /** Desktop column order (UploadMaindt): header => [row 2 label, row 3 hint]. */
    public static function columns(): array
    {
        $ms = config('fcc_planning_milestones');
        $cols = [
            'SNo' => ['', ''], 'Serial #' => ['Serial number', ''], 'Tag #' => ['Tag / part number', ''], 'Valve Model' => ['', ''],
            'Size' => ['', ''], 'Rating' => ['', ''], 'Material' => ['Body material', ''], 'Actuator Model' => ['', ''],
            'PO Receipt Date' => ['Order receipt', 'date'],
        ];
        $day = fn (string $code) => [$code => [$ms[$code][0], 'days']];
        foreach (['MS-1', 'MS-2', 'MS-3'] as $main) {
            $cols += $day($main) + ["{$main} Date" => ['Calculated', 'date']];
            foreach (array_keys($ms) as $code) {
                if (str_starts_with($code, $main.'.')) {
                    $cols += $day($code);
                }
            }
        }
        foreach (array_keys($ms) as $code) {
            if ($code === 'MS-4' || str_starts_with($code, 'MS-4.')) {
                $cols += $day($code);
            }
        }
        $cols += ['MS-4A Date' => ['Kit issue (forward)', 'calculated'], 'MS-4B Date' => ['Kit issue required (reverse)', 'calculated'],
            'MS-4BLot' => ['Kits group', 'lot'], 'MS-4BM Date' => ['Kit issue date of the lot', 'date'], 'MS-4C Date' => ['Revised kit issue', 'date']];
        foreach (array_keys($ms) as $code) {
            if ($code === 'MS-5' || str_starts_with($code, 'MS-5.')) {
                $cols += $day($code);
            }
        }
        $cols += ['MS-5B Date' => ['Production', 'calculated'], 'MS-5C Date' => ['Revised production', 'date']];
        foreach (array_keys($ms) as $code) {
            if ($code === 'MS-6' || str_starts_with($code, 'MS-6.')) {
                $cols += $day($code);
            }
        }

        return $cols + ['MS-6B Date' => ['Shipment', 'calculated'], 'MS-6BLot' => ['Shipment group', 'lot'],
            'MS-6BM Date' => ['Shipment date of the lot', 'date'], 'MS-6C Date' => ['Revised shipment', 'date'],
            'Total Lead Weeks' => ['', 'calculated'], 'Ex-Works Date' => ['From contract review', 'date'],
            'Shipment Days' => ['', 'days'], 'CDD' => ['From contract review', 'date']];
    }

    /**
     * Read the sheet: line id => schedule row (days, lots, dates), with the dates calculated.
     *
     * @return array<int, array<string, mixed>>
     */
    public function read(WorkOrder $wo, string $path): array
    {
        try {
            $sheet = IOFactory::load($path)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['schedule' => 'The file could not be read as an Excel workbook.']);
        }

        $cols = [];
        $last = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($c = 1; $c <= $last; $c++) {
            $name = trim((string) $this->value($sheet->getCell([$c, 1])));
            if ($name !== '') {
                $cols[strtolower($name)] = $c;
            }
        }
        if (! isset($cols['serial #'])) {
            throw ValidationException::withMessages(['schedule' => 'Column "Serial #" not found in row 1. Download the template and fill it in.']);
        }
        $cell = fn (string $header, int $row) => isset($cols[strtolower($header)]) ? $this->value($sheet->getCell([$cols[strtolower($header)], $row])) : null;

        $lines = $wo->lines()->get()->keyBy('serial_no');
        $codes = array_keys(config('fcc_planning_milestones'));
        $errors = [];
        $seen = [];
        $result = [];

        for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
            $serial = trim((string) $cell('Serial #', $row));
            if ($serial === '' || ($row < self::FIRST_ROW && ! isset($lines[$serial]))) {
                continue; // blank rows and the label rows 2-3
            }
            $label = "Row {$row} ({$serial})";
            $line = $lines[$serial] ?? null;
            if ($line === null) {
                $errors[] = "{$label}: serial number is not in work order {$wo->wo_no}.";

                continue;
            }
            if (isset($seen[$serial])) {
                $errors[] = "{$label}: serial number is repeated (also in row {$seen[$serial]}).";

                continue;
            }
            $seen[$serial] = $row;

            $days = [];
            foreach ($codes as $code) {
                $v = $cell($code, $row);
                if ($v === null || trim((string) $v) === '' || trim((string) $v) === '-') {
                    continue;
                }
                if (! is_numeric($v) || (int) $v != $v || $v < 0) {
                    $errors[] = "{$label}: {$code} must be a whole number of days (found \"{$v}\").";

                    continue;
                }
                $days[$code] = (int) $v;
            }

            $receipt = $this->date($cell('PO Receipt Date', $row)) ?? $wo->po_receipt_date?->format('Y-m-d');
            if ($receipt === null) {
                $errors[] = "{$label}: PO Receipt Date is empty.";
            }
            $exworks = $line->exworks_date?->format('Y-m-d');
            if ($exworks === null) {
                $errors[] = "{$label}: there is no accepted ex-works date. Enter it in Contract Review > CDD.";
            }

            $values = [
                'po_receipt_date' => $receipt, 'days' => $days, 'exworks_date' => $exworks, 'cdd' => $line->cdd?->format('Y-m-d'),
                'kit_lot' => $this->lot($cell('MS-4BLot', $row)), 'shipment_lot' => $this->lot($cell('MS-6BLot', $row)),
                'ms4bm_date' => null, 'ms4c_date' => null, 'ms5c_date' => null, 'ms6bm_date' => null, 'ms6c_date' => null, 'total_lead_weeks' => null,
            ];
            foreach (self::GIVEN_DATES as $header => $field) {
                $raw = $cell($header, $row);
                if ($raw !== null && trim((string) $raw) !== '' && ($values[$field] = $this->date($raw)) === null) {
                    $errors[] = "{$label}: {$header} is not a date (found \"{$raw}\").";
                }
            }

            $values = ScheduleCalculator::plan($values);
            if ($values['ms4bm_date'] !== null) {
                $values = ScheduleCalculator::kitIssue($values, $values['ms4bm_date']);
            }
            if ($values['ms6bm_date'] !== null) {
                $values = ScheduleCalculator::shipment($values, $values['ms6bm_date']);
            }
            $result[$line->id] = $values;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['schedule' => $errors]);
        }
        if ($result === []) {
            throw ValidationException::withMessages(['schedule' => 'No serial numbers found (data starts at row '.self::FIRST_ROW.', column "Serial #").']);
        }

        return $result;
    }

    /** Template with the order's serial numbers filled in (desktop buttonExport_Click). */
    public function template(WorkOrder $wo): Spreadsheet
    {
        $wo->loadMissing('lines');
        $cols = self::columns();
        $headers = array_keys($cols);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Manufacturing Schedule');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray(array_column($cols, 0), null, 'A2');
        $sheet->fromArray(array_column($cols, 1), null, 'A3');
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->getStyle("A2:{$lastCol}3")->getFont()->setItalic(true)->getColor()->setRGB('6B7280');

        $at = array_flip($headers);
        $r = self::FIRST_ROW;
        foreach ($wo->lines as $i => $line) {
            $values = [
                'SNo' => $i + 1, 'Serial #' => $line->serial_no, 'Tag #' => $line->tag_no ?? $line->part_no,
                'Valve Model' => $line->kind === 'valve' ? $line->model : $line->description, 'Size' => $line->valve_size,
                'Rating' => $line->rating, 'Material' => $line->body_material, 'Actuator Model' => ($line->spec ?? [])['ACTUATOR TYPE'] ?? null,
                'PO Receipt Date' => $wo->po_receipt_date?->format('d-M-Y'),
                'Ex-Works Date' => $line->exworks_date?->format('d-M-Y'), 'CDD' => $line->cdd?->format('d-M-Y'),
            ];
            foreach ($values as $header => $value) {
                $sheet->setCellValue([$at[$header] + 1, $r], $value);
            }
            $r++;
        }
        foreach (range(1, count($headers)) as $i) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->freezePane('C'.self::FIRST_ROW);

        return $book;
    }

    public function templateResponse(WorkOrder $wo): StreamedResponse
    {
        $book = $this->template($wo);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, "Manufacturing Schedule-{$wo->wo_no}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Excel date number, or text such as 05-Nov-2026, 05-11-2026, 05/11/2026 or 2026-11-05. */
    private function date(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '' || trim((string) $value) === '-') {
            return null;
        }
        if (is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        foreach (['!d-M-Y', '!d-m-Y', '!d/m/Y', '!Y-m-d', '!d-M-y', '!d.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, trim((string) $value));
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function lot(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 10);
    }

    private function value(Cell $cell): mixed
    {
        $value = $cell->isFormula() ? $cell->getCalculatedValue() : $cell->getValue();

        return $value instanceof RichText ? $value->getPlainText() : $value;
    }
}
