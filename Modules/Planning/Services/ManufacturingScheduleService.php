<?php

namespace Modules\Planning\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Planning\Models\ManufacturingSchedule;
use Modules\Planning\Models\ManufacturingScheduleLine;
use Modules\Sales\Models\ContractReview;
use Modules\Sales\Models\WorkOrder;

/**
 * Planning of a work order from order to shipment (CR Rev 4.4, 4.1; desktop
 * crandorderentryplan buttonSaveDraft / Save / BtuttonRealease).
 */
class ManufacturingScheduleService
{
    /** Fields of a schedule row that are stored. */
    public const ROW_FIELDS = [
        'po_receipt_date', 'days', 'ms1_date', 'ms2_date', 'ms3_date', 'ms4a_date', 'ms4b_date', 'kit_lot', 'ms4bm_date', 'ms4c_date',
        'ms5b_date', 'ms5c_date', 'ms6b_date', 'shipment_lot', 'ms6bm_date', 'ms6c_date', 'exworks_date', 'cdd', 'total_lead_weeks',
    ];

    /** "New lists only the work orders for which a CR has been released." */
    public function start(WorkOrder $wo, User $by): ManufacturingSchedule
    {
        if ($wo->contractReview?->stage !== ContractReview::APPROVED && ! ManufacturingSchedule::where('work_order_id', $wo->id)->exists()) {
            throw ValidationException::withMessages(['schedule' => "The contract review of {$wo->wo_no} is not approved yet."]);
        }

        $schedule = ManufacturingSchedule::firstWhere('work_order_id', $wo->id);
        if ($schedule === null) {
            $schedule = (new ManufacturingSchedule)->forceFill(['work_order_id' => $wo->id, 'created_by' => $by->id, 'updated_by' => $by->id]);
            $schedule->save();
        }

        return $schedule;
    }

    /**
     * Save the rows as they are (draft).
     *
     * @param  array<int, array<string, mixed>>  $rows  work order line id => row
     */
    public function saveDraft(ManufacturingSchedule $schedule, array $rows, ?string $remarks, User $by): ManufacturingSchedule
    {
        $this->assertEditable($schedule);

        return DB::transaction(function () use ($schedule, $rows, $remarks, $by) {
            $lineIds = $schedule->workOrder->lines()->pluck('id')->all();
            foreach (array_intersect_key($rows, array_flip($lineIds)) as $lineId => $row) {
                ManufacturingScheduleLine::updateOrCreate(
                    ['manufacturing_schedule_id' => $schedule->id, 'work_order_line_id' => $lineId],
                    array_intersect_key($row, array_flip(self::ROW_FIELDS)),
                );
            }
            $schedule->forceFill(['remarks' => $remarks, 'updated_by' => $by->id, 'status' => ManufacturingSchedule::DRAFT])->save();

            return $schedule->fresh();
        });
    }

    /**
     * What is missing before the schedule can be saved for release.
     *
     * @return list<string>
     */
    public function problems(ManufacturingSchedule $schedule): array
    {
        $rows = $schedule->lines()->get()->keyBy('work_order_line_id');
        $problems = [];
        foreach ($schedule->workOrder->lines()->get() as $line) {
            $row = $rows[$line->id] ?? null;
            if ($row === null || $row->ms4a_date === null) {
                $problems[] = "{$line->serial_no}: upload the manufacturing schedule (milestone days MS-1 to MS-4).";

                continue;
            }
            if ($row->ms4b_date === null) {
                $problems[] = "{$line->serial_no}: MS-4B could not be calculated (ex-works date and MS-5 / MS-6 days needed).";
            }
            if ($row->ms4bm_date === null) {
                $problems[] = "{$line->serial_no}: give the kit issue date (MS-4BM) of its kits group.";
            }
            if ($row->ms6bm_date === null) {
                $problems[] = "{$line->serial_no}: give the shipment date (MS-6BM) of its shipment group.";
            }
        }

        return $problems;
    }

    /** Save the details for verification and release (desktop Save()). */
    public function submit(ManufacturingSchedule $schedule, User $by): ManufacturingSchedule
    {
        $this->assertEditable($schedule);
        if (($problems = $this->problems($schedule)) !== []) {
            throw ValidationException::withMessages(['schedule' => $problems]);
        }
        $schedule->forceFill(['status' => ManufacturingSchedule::SAVED, 'saved_by' => $by->id, 'saved_at' => now(), 'updated_by' => $by->id])->save();

        return $schedule;
    }

    /** Release the work order for manufacturing (desktop BtuttonRealease). */
    public function release(ManufacturingSchedule $schedule, User $by): ManufacturingSchedule
    {
        if ($schedule->status !== ManufacturingSchedule::SAVED) {
            throw ValidationException::withMessages(['schedule' => 'Save the schedule before releasing it.']);
        }
        $schedule->forceFill([
            'status' => ManufacturingSchedule::RELEASED, 'issue_no' => $schedule->issue_no + 1,
            'released_by' => $by->id, 'released_at' => now(), 'updated_by' => $by->id,
        ])->save();

        return $schedule;
    }

    /** Reopen a released schedule for changes (desktop Btn_Amd); the next release raises the issue. */
    public function amend(ManufacturingSchedule $schedule, User $by): ManufacturingSchedule
    {
        if ($schedule->status !== ManufacturingSchedule::RELEASED) {
            throw ValidationException::withMessages(['schedule' => 'Only a released schedule can be amended.']);
        }
        $schedule->forceFill(['status' => ManufacturingSchedule::DRAFT, 'updated_by' => $by->id])->save();

        return $schedule;
    }

    private function assertEditable(ManufacturingSchedule $schedule): void
    {
        if (! $schedule->editable()) {
            throw ValidationException::withMessages(['schedule' => 'The schedule is released. Amend it to make changes.']);
        }
    }
}
