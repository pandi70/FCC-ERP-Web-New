<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Non-standard requirement, deviation or unstated requirement (CROEDeviations). */
class ContractReviewRequirement extends Model
{
    protected $guarded = ['id', 'contract_review_id'];

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
        ];
    }
}
