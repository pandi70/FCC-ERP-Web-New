<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Customer supplied part for a serial number (WorkorderCSP). */
class ContractReviewCsp extends Model
{
    protected $table = 'contract_review_csp';

    protected $guarded = ['id', 'contract_review_id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'estimated_cost' => 'decimal:2',
        ];
    }
}
