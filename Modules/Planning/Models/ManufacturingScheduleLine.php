<?php

namespace Modules\Planning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sales\Models\WorkOrderLine;

/** One serial number of a manufacturing schedule (PlnManufacturingSchedule row). */
class ManufacturingScheduleLine extends Model
{
    /** Dates kept per serial number, in milestone order. */
    public const DATES = [
        'po_receipt_date', 'ms1_date', 'ms2_date', 'ms3_date', 'ms4a_date', 'ms4b_date', 'ms4bm_date', 'ms4c_date',
        'ms5b_date', 'ms5c_date', 'ms6b_date', 'ms6bm_date', 'ms6c_date', 'exworks_date', 'cdd',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return array_fill_keys(self::DATES, 'date:Y-m-d') + ['days' => 'array'];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ManufacturingSchedule::class, 'manufacturing_schedule_id');
    }

    public function workOrderLine(): BelongsTo
    {
        return $this->belongsTo(WorkOrderLine::class);
    }
}
