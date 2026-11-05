<?php

namespace Tests\Feature\Sales;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Sales\Livewire\ContractReviewForm;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewService;
use Modules\Sales\Services\PriceSheetService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Price verification sheet (Commercial & shipping > Pricing), checked against the
 * desktop CRandOrderEntry price upload rules and formulas.
 */
class PriceSheetTest extends SalesTestCase
{
    private WorkOrder $wo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wo = $this->workOrder(['currency_id' => 2, 'exchange_factor' => 1, 'total_value' => 8584]); // 2 valves + 1 spare
        $service = app(ContractReviewService::class);
        $service->generateSerials($service->start($this->wo, $this->user), $this->items(), $this->user);
    }

    /**
     * A sheet laid out like "Price verification.xlsx": fractions for percentages and
     * formulas in L, S, U, V, W and AB, exactly as in the model file.
     *
     * @param  array<int, array<string, mixed>>  $overrides  row index => header => value
     */
    private function sheet(array $overrides = []): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Price verification');
        $sheet->fromArray(PriceSheetService::HEADERS, null, 'A1');
        $col = fn (string $h) => Coordinate::stringFromColumnIndex(array_search($h, PriceSheetService::HEADERS, true) + 1);

        $prices = [2740, 3284, 3142];
        foreach ($this->wo->lines()->get()->values() as $i => $line) {
            $r = $i + 2;
            $values = [
                'Serial Number' => $line->serial_no, 'TagNo / PartNo' => $line->tag_no ?? $line->part_no, 'PO Item No' => $i + 1,
                'Ship To' => 'A', 'Mode of Shipment' => 'Sea', 'Valve with Spares' => 'No',
                'LP Factor(%)' => 1, 'Discount LP(%)' => 0, 'Mark-up Cost B/O' => 0, 'Mark-up % B/O' => 0.18,
                'Mark-up Cost Manuf' => 0, 'Mark-up % Manuf' => 0.18, 'Agency Commission(%)' => 0,
                'Currency' => 'USD', 'Exchange Factor' => 1, 'PO Unit Price' => $prices[$i], 'PO Qty' => (float) $line->quantity, 'WONum' => $this->wo->wo_no,
            ];
            foreach (array_replace($values, $overrides[$i] ?? []) as $header => $value) {
                $sheet->setCellValue($col($header).$r, $value);
            }
            $sheet->setCellValue("L{$r}", "=Z{$r}");
            $sheet->setCellValue("S{$r}", "=+(M{$r}*N{$r})+P{$r}+R{$r}");
            $sheet->setCellValue("U{$r}", "=Z{$r}");
            $sheet->setCellValue("V{$r}", "=Z{$r}");
            $sheet->setCellValue("W{$r}", "=+(1-(S{$r}/U{$r}))*100");
            $sheet->setCellValue("AB{$r}", "=+AA{$r}*Z{$r}*Y{$r}");
        }
        $path = tempnam(sys_get_temp_dir(), 'price').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_upload_through_the_screen_and_save_draft(): void
    {
        $component = Livewire::test(ContractReviewForm::class, ['workOrder' => $this->wo])
            ->set('priceExcel', UploadedFile::fake()->createWithContent('Price verification.xlsx', file_get_contents($this->sheet())))
            ->call('uploadPrices')
            ->assertHasNoErrors()
            ->assertSee('Price verification sheet loaded for 3 serial number(s)');
        $this->assertContains('4bST', $component->get('changedSections'));

        $component->call('save');
        $first = $this->wo->lines()->orderBy('id')->first();
        $this->assertSame('2740.00', (string) $first->unit_price);     // PO Unit Price -> serial unit price
        $this->assertSame('2740.00', (string) $first->lp_total);       // formula =Z2 read as its result
        $this->assertSame('100.0000', (string) $first->lp_factor);     // 1 -> 100 %
        $this->assertSame('18.00', (string) $first->markup_bo_pct);    // 0.18 -> 18 %
        $this->assertSame('2740.00', (string) $first->exworks_unpacked);
        $this->assertSame('A', $first->ship_to_code);
        $this->assertSame('Sea', $first->despatch_mode);
        $this->assertSame('1', $first->po_sl_no);
        $this->assertSame('0.00', (string) $first->exp_gross_margin);  // cost of sales 2740 vs unit price 2740
    }

    public function test_derived_values_follow_the_desktop_formulas(): void
    {
        // Cost of sales = round(LP total x LP factor + mark-up costs) = 10000 x 0.75 + 300 + 200 = 8000
        // Unit price w/o agency = round((1 - 5%) x 84.25 x 120) = 9605 (rounded from 9604.5)
        // Gross margin = round((1 - 8000 / 9605) x 100) = 17
        $calc = PriceSheetService::derived(['lp_total' => '10000', 'lp_factor' => '75', 'markup_cost_bo' => '300',
            'markup_cost_mfg' => '200', 'agency_commission_pct' => '5', 'unit_price' => '120'], '84.25');

        $this->assertSame(['cost_of_sales' => '8000', 'unit_price_no_agency' => '9605', 'gross_margin' => '17'], $calc);
    }

    public function test_agency_commission_must_be_the_same_on_all_rows(): void
    {
        $this->expectRejection([1 => ['Agency Commission(%)' => 0.05]], 'agency commission must be the same');
    }

    public function test_unknown_serial_number_is_rejected(): void
    {
        $this->expectRejection([0 => ['Serial Number' => '999999-001-001']], 'Upload the Valve_Spec (BOM) sheet first');
    }

    public function test_sheet_of_another_work_order_is_rejected(): void
    {
        $this->expectRejection([0 => ['WONum' => '260101EX']], 'expected '.$this->wo->wo_no);
    }

    public function test_po_qty_must_match_the_serial_number(): void
    {
        $this->expectRejection([2 => ['PO Qty' => 5]], 'differs from the serial number quantity');
    }

    public function test_template_lists_the_serial_numbers(): void
    {
        $book = app(PriceSheetService::class)->template($this->wo);
        $sheet = $book->getSheetByName('Price verification');

        $this->assertSame('Serial Number', $sheet->getCell('A1')->getValue());
        $this->assertSame($this->wo->lines()->orderBy('item_no')->orderBy('unit_no')->first()->serial_no, $sheet->getCell('A2')->getValue());
        $this->assertSame($this->wo->wo_no, $sheet->getCell('AC2')->getValue());
        $this->get(route('sales.croe.price-template', $this->wo))->assertOk()->assertDownload("Price verification-{$this->wo->wo_no}.xlsx");
    }

    /** @param array<int, array<string, mixed>> $overrides */
    private function expectRejection(array $overrides, string $message): void
    {
        try {
            app(PriceSheetService::class)->read($this->wo, $this->sheet($overrides));
            $this->fail('The sheet should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' | ', $e->errors()['price']));
        }
    }
}
