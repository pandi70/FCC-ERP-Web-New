<?php

namespace Modules\Planning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sales\Models\WorkOrder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Manufacturing schedule of one work order (CR Rev 4.4, 4.1 Order to shipment).
 *
 *   draft ──save──▶ saved ──release──▶ released ──amend──▶ draft
 */
class ManufacturingSchedule extends Model
{
    use LogsActivity;

    public const DRAFT = 'draft';

    public const SAVED = 'saved';

    public const RELEASED = 'released';

    protected $guarded = ['id', 'work_order_id', 'status', 'issue_no', 'saved_by', 'saved_at', 'released_by', 'released_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['saved_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ManufacturingScheduleLine::class)->orderBy('work_order_line_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function editable(): bool
    {
        return $this->status !== self::RELEASED;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'issue_no', 'remarks'])->logOnlyDirty();
    }
}
