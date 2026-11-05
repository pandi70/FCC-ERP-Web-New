<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An approved issue of a contract review with the full approved data (CROERevHis + snapshot). */
class ContractReviewRevision extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'snapshot' => 'array', 'completed_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
