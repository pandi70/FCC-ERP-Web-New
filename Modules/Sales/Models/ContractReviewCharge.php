<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Other charge (WOMaster OtherCharges). */
class ContractReviewCharge extends Model
{
    protected $guarded = ['id', 'contract_review_id'];

    protected function casts(): array
    {
        return [
            'charge_id' => 'integer',
            'value' => 'decimal:2',
        ];
    }
}
