<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Milestone payment (CROEMPDetails). */
class ContractReviewMilestone extends Model
{
    protected $guarded = ['id', 'contract_review_id'];

    protected function casts(): array
    {
        return [
            'milestone_id' => 'integer',
            'credit_term_id' => 'integer',
            'percent' => 'decimal:3',
            'expected_proforma_date' => 'date',
            'expected_collection_date' => 'date',
        ];
    }
}
