<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Earlier customer PO details of a work order (WOCustPOHistory). */
class WorkOrderPoHistory extends Model
{
    protected $table = 'work_order_po_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['po_date' => 'date', 'po_receipt_date' => 'date'];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
