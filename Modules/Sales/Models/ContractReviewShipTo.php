<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Ship-to address A-D (CROEShipToAddress). */
class ContractReviewShipTo extends Model
{
    protected $table = 'contract_review_ship_to';

    protected $guarded = ['id', 'contract_review_id'];
}
