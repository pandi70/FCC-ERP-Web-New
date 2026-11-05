<?php

namespace Tests\Feature\Planning;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Planning\Livewire\ScheduleForm;
use Modules\Planning\Livewire\ScheduleList;
use Modules\Planning\Models\ManufacturingSchedule;
use Modules\Planning\Services\ManufacturingScheduleService;
use Modules\Planning\Services\ScheduleSheetService;
use Modules\Planning\Support\ScheduleCalculator;
use Modules\Sales\Models\WorkOrder;
use Modules\Sales\Services\ContractReviewService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Sales\SalesTestCase;

/**
 * Manufacturing schedule (CR Rev 4.4, 4.1), checked against the desktop crandorderentryplan
 * upload and date rules.
 */
class ManufacturingScheduleTest extends SalesTestCase
{
    private WorkOrder $wo;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->userWith(...array_merge(array_keys(config('fcc_permissions.sales')), array_keys(config('fcc_permissions.planning'))));
        $this->loginAs($this->user);

        $this->wo = $this->releasedOrder();
    }

    /** Work order with an approved contract review and ex-works date 30-06-2026 on every serial. */
    private function releasedOrder(): WorkOrder
    {
        $wo = $this->workOrder(['customer_po_date' => '2025-12-30', 'po_receipt_date' => '2026-01-01']);
        $service = app(ContractReviewService::class);
        $cr = $this->readyReview($wo);
        $wo->lines()->update(['exworks_date' => '2026-06-30']);
        $service->complete($cr->fresh(), 'First issue', $this->user);
        $service->approve($cr->fresh(), $this->user);

        return $wo->fresh();
    }

    /**
     * The downloaded template with days and groups filled in, as a planner would.
     *
     * @param  array<int, array<string, mixed>>  $overrides  row index => header => value
     */
    private function sheet(array $overrides = []): string
    {
        $book = app(ScheduleSheetService::class)->template($this->wo);
        $sheet = $book->getActiveSheet();
        $at = array_flip(array_keys(ScheduleSheetService::columns()));
        $lots = [['K1', 'S1'], ['K1', 'S1'], ['K2', 'S1']];

        foreach ($this->wo->lines()->get()->values() as $i => $line) {
            $values = array_replace([
                'MS-1.1' => 10, 'MS-2' => 20, 'MS-3' => 15, 'MS-4' => 30, 'MS-5' => 25, 'MS-6' => 10, 'MS-6.1' => 7,
                'MS-4BLot' => $lots[$i][0], 'MS-6BLot' => $lots[$i][1],
            ], $overrides[$i] ?? []);
            foreach ($values as $header => $value) {
                $sheet->setCellValue([$at[$header] + 1, ScheduleSheetService::FIRST_ROW + $i], $value);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'sched').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private function upload(string $path): Testable
    {
        return Livewire::test(ScheduleForm::class, ['workOrder' => $this->wo])
            ->set('sheet', UploadedFile::fake()->createWithContent('Manufacturing Schedule.xlsx', file_get_contents($path)))
            ->call('upload');
    }

    public function test_dates_forward_from_po_receipt_and_reverse_from_ex_works(): void
    {
        $row = ScheduleCalculator::plan(['po_receipt_date' => '2026-01-01', 'exworks_date' => '2026-06-30',
            'days' => ['MS-1.1' => 10, 'MS-2' => 20, 'MS-3' => 15, 'MS-4' => 30, 'MS-5' => 25, 'MS-6.1' => 7, 'MS-6.2' => 3]]);

        $this->assertSame('2026-01-11', $row['ms1_date']);  // MS-1 has no days of its own: sum of MS-1.1
        $this->assertSame('2026-01-31', $row['ms2_date']);
        $this->assertSame('2026-02-15', $row['ms3_date']);
        $this->assertSame('2026-03-17', $row['ms4a_date']); // kit issue, forward
        $this->assertSame('2026-06-30', $row['ms6b_date']); // = ex-works
        $this->assertSame('2026-06-20', $row['ms5b_date']); // - MS-6 (7 + 3)
        $this->assertSame('2026-05-26', $row['ms4b_date']); // - MS-5 (25), kit issue required
        $this->assertFalse(ScheduleCalculator::late($row));

        $row = ScheduleCalculator::kitIssue($row, '2026-04-01');
        $this->assertSame(['2026-04-01', '2026-04-26', '2026-05-06'], [$row['ms4bm_date'], $row['ms5b_date'], $row['ms6b_date']]);

        $row = ScheduleCalculator::shipment($row, '2026-05-10');
        $this->assertSame(18, $row['total_lead_weeks']); // 129 days / 7 = 18.4
        $this->assertSame(19, ScheduleCalculator::leadWeeks('2026-01-01', '2026-05-14')); // 133 / 7 = 19, 18.5 rounds up
    }

    public function test_new_list_shows_orders_with_a_released_contract_review(): void
    {
        $notReleased = $this->workOrder(['loi_no' => 'LOI-2']);

        Livewire::test(ScheduleList::class)
            ->assertSee($this->wo->wo_no)
            ->assertDontSee($notReleased->wo_no)
            ->assertSee('Proceed for planning');
    }

    public function test_upload_group_dates_save_release_and_amend(): void
    {
        $component = $this->upload($this->sheet())
            ->assertHasNoErrors()
            ->assertSee('Manufacturing schedule loaded for 3 serial number(s)');

        $first = $this->wo->lines()->orderBy('id')->first();
        $row = $component->get('rows')[$first->id];
        $this->assertSame(['2026-03-17', '2026-05-26', 'K1', 'S1'], [$row['ms4a_date'], $row['ms4b_date'], $row['kit_lot'], $row['shipment_lot']]);

        // Saving for release needs the kit issue and shipment dates of every group
        $component->call('submit')->assertHasErrors('schedule');

        $component->set('kitLot', 'K1')->set('kitDate', '2026-04-01')->call('applyKitDate')
            ->assertSee('given to 2 serial number(s)')
            ->set('kitLot', 'K2')->set('kitDate', '2026-04-10')->call('applyKitDate')
            ->set('shipLot', 'S1')->set('shipDate', '2026-05-10')->call('applyShipmentDate')
            ->assertSee('given to 3 serial number(s)')
            ->set("rows.{$first->id}.ms4c_date", '2026-04-05')
            ->call('submit')
            ->assertHasNoErrors();

        $schedule = ManufacturingSchedule::firstWhere('work_order_id', $this->wo->id);
        $this->assertSame(ManufacturingSchedule::SAVED, $schedule->status);
        $saved = $schedule->lines()->where('work_order_line_id', $first->id)->first();
        $this->assertSame('2026-04-01', $saved->ms4bm_date->format('Y-m-d'));
        $this->assertSame('2026-04-26', $saved->ms5b_date->format('Y-m-d'));
        $this->assertSame('2026-04-05', $saved->ms4c_date->format('Y-m-d'));
        $this->assertSame(18, $saved->total_lead_weeks);
        $this->assertSame(10, $saved->days['MS-1.1']);

        $component->call('release')->assertSee('Released for manufacturing (issue 1)')->assertSet('readOnly', true);
        $component->call('amend')->assertSet('readOnly', false);
        $this->assertSame(ManufacturingSchedule::DRAFT, $schedule->fresh()->status);
        $this->assertSame(1, $schedule->fresh()->issue_no);
    }

    public function test_repeated_or_unknown_serial_numbers_and_bad_days_are_rejected(): void
    {
        $serial = $this->wo->lines()->orderBy('id')->first()->serial_no;

        $this->expectRejection([1 => ['Serial #' => $serial]], 'serial number is repeated');
        $this->expectRejection([0 => ['Serial #' => '999999-001-001']], 'is not in work order');
        $this->expectRejection([2 => ['MS-3' => 'two weeks']], 'MS-3 must be a whole number of days');
    }

    public function test_serial_without_accepted_ex_works_date_is_rejected(): void
    {
        $this->wo->lines()->orderBy('id')->limit(1)->update(['exworks_date' => null]);

        $this->expectRejection([], 'there is no accepted ex-works date');
    }

    public function test_late_kit_issue_is_shown_in_red(): void
    {
        $this->upload($this->sheet([0 => ['MS-4' => 200]]))->assertSeeHtml('color:#b91c1c;font-weight:600');
    }

    public function test_release_needs_its_own_permission_and_contract_review_must_be_released(): void
    {
        $planner = $this->userWith('planning.schedule.view', 'planning.schedule.update');
        $schedule = app(ManufacturingScheduleService::class)->start($this->wo, $this->user);
        $schedule->forceFill(['status' => ManufacturingSchedule::SAVED])->save();

        $this->loginAs($planner);
        Livewire::test(ScheduleForm::class, ['workOrder' => $this->wo])->call('release')->assertForbidden();

        $this->expectException(ValidationException::class);
        app(ManufacturingScheduleService::class)->start($this->workOrder(['loi_no' => 'LOI-3']), $this->user);
    }

    public function test_template_lists_the_serial_numbers_from_row_four(): void
    {
        $this->get(route('planning.schedules.template', $this->wo))->assertOk()->assertDownload("Manufacturing Schedule-{$this->wo->wo_no}.xlsx");

        $sheet = IOFactory::load($this->sheet())->getActiveSheet();
        $this->assertSame('Serial #', $sheet->getCell('B1')->getValue());
        $this->assertSame($this->wo->lines()->first()->serial_no, $sheet->getCell('B4')->getValue());
    }

    /** @param array<int, array<string, mixed>> $overrides */
    private function expectRejection(array $overrides, string $message): void
    {
        try {
            app(ScheduleSheetService::class)->read($this->wo, $this->sheet($overrides));
            $this->fail('The sheet should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' | ', $e->errors()['schedule']));
        }
    }
}
