<?php

namespace Modules\Planning\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Planning\Models\ManufacturingSchedule;
use Modules\Planning\Models\ManufacturingScheduleLine;
use Modules\Planning\Services\ManufacturingScheduleService;
use Modules\Planning\Services\ScheduleSheetService;
use Modules\Planning\Support\ScheduleCalculator;
use Modules\Sales\Models\WorkOrder;

/**
 * PlaningOutput, Manufacturing Schedule (CR Rev 4.4, 4.1; desktop crandorderentryplan):
 *   1. download the sheet, fill the milestone days and the kits / shipment groups, upload it
 *   2. give the kit issue date (MS-4BM) of each kits group
 *   3. give the shipment date (MS-6BM) of each shipment group
 *   4. save, then release for manufacturing
 */
class ScheduleForm extends Component
{
    use WithFileUploads;

    public int $workOrderId;

    public bool $readOnly = true;

    public bool $viewOnly = false;

    public string $notice = '';

    /** @var array<int, array<string, mixed>> work order line id => schedule row */
    public array $rows = [];

    public ?string $remarks = null;

    public $sheet = null;

    public string $kitLot = '';

    public ?string $kitDate = null;

    public string $shipLot = '';

    public ?string $shipDate = null;

    public function mount(WorkOrder $workOrder): void
    {
        Gate::authorize('planning.schedule.view');
        $this->workOrderId = $workOrder->id;
        $this->viewOnly = request()->query('mode') === 'view';
        $this->load();
    }

    public function upload(ScheduleSheetService $sheets): void
    {
        $this->authorizeEdit();
        $this->validate(['sheet' => ['required', 'file', 'mimes:xlsx,xls,xlsm', 'max:5120']], [], ['sheet' => 'Excel file']);

        $read = $sheets->read($this->workOrder(), $this->sheet->getRealPath());
        $this->sheet = null;
        foreach ($read as $lineId => $row) {
            $this->rows[$lineId] = $row;
        }
        $this->notice = 'Manufacturing schedule loaded for '.count($read).' serial number(s). Give the kit issue and shipment dates per group, then save.';
    }

    /** Step 2: kit issue date of a kits group (desktop "MS-4B Dt"). */
    public function applyKitDate(): void
    {
        $this->authorizeEdit();
        $this->validate(['kitLot' => ['required', 'string'], 'kitDate' => ['required', 'date']], [], ['kitLot' => 'kits group', 'kitDate' => 'kit issue date']);
        $count = $this->applyToLot('kit_lot', $this->kitLot, fn (array $row) => ScheduleCalculator::kitIssue($row, $this->kitDate));
        $this->notice = "Kit issue date {$this->display($this->kitDate)} given to {$count} serial number(s); production and shipment dates recalculated.";
    }

    /** Step 3: shipment date of a shipment group (desktop "MS-6B Dt"). */
    public function applyShipmentDate(): void
    {
        $this->authorizeEdit();
        $this->validate(['shipLot' => ['required', 'string'], 'shipDate' => ['required', 'date']], [], ['shipLot' => 'shipment group', 'shipDate' => 'shipment date']);
        $count = $this->applyToLot('shipment_lot', $this->shipLot, fn (array $row) => ScheduleCalculator::shipment($row, $this->shipDate));
        $this->notice = "Shipment date {$this->display($this->shipDate)} given to {$count} serial number(s); total lead weeks calculated.";
    }

    public function saveDraft(ManufacturingScheduleService $service): void
    {
        $this->authorizeEdit();
        $this->persist($service);
        $this->notice = 'Draft saved.';
    }

    /** Desktop Save(): stores the schedule for verification and release. */
    public function submit(ManufacturingScheduleService $service): void
    {
        $this->authorizeEdit();
        $service->submit($this->persist($service), auth()->user());
        $this->load();
        $this->notice = 'Schedule saved. It can now be verified and released for manufacturing.';
    }

    public function release(ManufacturingScheduleService $service): void
    {
        Gate::authorize('planning.schedule.release');
        $schedule = $service->release($this->schedule() ?? abort(404), auth()->user());
        $this->load();
        $this->notice = "Released for manufacturing (issue {$schedule->issue_no}).";
    }

    public function amend(ManufacturingScheduleService $service): void
    {
        Gate::authorize('planning.schedule.update');
        $service->amend($this->schedule() ?? abort(404), auth()->user());
        $this->load();
        $this->notice = 'Schedule reopened for changes. Save and release it again to raise the issue.';
    }

    public function render(): View
    {
        $wo = $this->workOrder()->load('customer:id,company_name', 'contractReview:id,work_order_id,stage,issue_no', 'lines');
        $rows = $this->rows;

        return view('planning::livewire.schedule-form', [
            'wo' => $wo,
            'schedule' => $this->schedule(),
            'milestones' => config('fcc_planning_milestones'),
            'kitLots' => $this->lots('kit_lot'),
            'shipLots' => $this->lots('shipment_lot'),
            'late' => array_keys(array_filter($rows, fn ($r) => ScheduleCalculator::late($r))),
        ]);
    }

    private function persist(ManufacturingScheduleService $service): ManufacturingSchedule
    {
        $this->validate([
            'rows.*.kit_lot' => ['nullable', 'string', 'max:10'], 'rows.*.shipment_lot' => ['nullable', 'string', 'max:10'],
            'rows.*.ms4c_date' => ['nullable', 'date'], 'rows.*.ms5c_date' => ['nullable', 'date'], 'rows.*.ms6c_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [], ['rows.*.kit_lot' => 'kits group', 'rows.*.shipment_lot' => 'shipment group']);

        $rows = array_map(fn (array $r) => array_map(fn ($v) => $v === '' ? null : $v, $r), $this->rows);
        $schedule = $service->start($this->workOrder(), auth()->user());

        return $service->saveDraft($schedule, $rows, $this->remarks, auth()->user());
    }

    private function applyToLot(string $field, string $lot, callable $apply): int
    {
        $count = 0;
        foreach ($this->rows as $id => $row) {
            if ($lot === '*' || (string) ($row[$field] ?? '') === $lot) {
                $this->rows[$id] = $apply($row);
                $count++;
            }
        }

        return $count;
    }

    /** @return list<string> */
    private function lots(string $field): array
    {
        $lots = array_unique(array_filter(array_map(fn ($r) => (string) ($r[$field] ?? ''), $this->rows), fn ($v) => $v !== ''));
        sort($lots, SORT_NATURAL);

        return $lots;
    }

    private function load(): void
    {
        $wo = $this->workOrder()->load('lines');
        $schedule = $this->schedule();
        $saved = $schedule?->lines()->get()->keyBy('work_order_line_id') ?? collect();

        $this->rows = [];
        foreach ($wo->lines as $line) {
            $this->rows[$line->id] = isset($saved[$line->id]) ? $this->fromModel($saved[$line->id]) : [
                'po_receipt_date' => $wo->po_receipt_date?->format('Y-m-d'), 'days' => [],
                'exworks_date' => $line->exworks_date?->format('Y-m-d'), 'cdd' => $line->cdd?->format('Y-m-d'),
            ];
        }
        $this->remarks = $schedule?->remarks;
        $this->readOnly = $this->viewOnly || ! Gate::allows('planning.schedule.update')
            || ($schedule !== null && ! $schedule->editable());
    }

    /** @return array<string, mixed> */
    private function fromModel(ManufacturingScheduleLine $line): array
    {
        $row = ['days' => $line->days ?? [], 'kit_lot' => $line->kit_lot, 'shipment_lot' => $line->shipment_lot, 'total_lead_weeks' => $line->total_lead_weeks];
        foreach (ManufacturingScheduleLine::DATES as $field) {
            $row[$field] = $line->{$field}?->format('Y-m-d');
        }

        return $row;
    }

    private function authorizeEdit(): void
    {
        abort_if($this->readOnly, 403);
        Gate::authorize('planning.schedule.update');
    }

    private function display(?string $date): string
    {
        return $date ? date('d-m-Y', strtotime($date)) : '';
    }

    private function workOrder(): WorkOrder
    {
        return WorkOrder::findOrFail($this->workOrderId);
    }

    private function schedule(): ?ManufacturingSchedule
    {
        return ManufacturingSchedule::firstWhere('work_order_id', $this->workOrderId);
    }
}
