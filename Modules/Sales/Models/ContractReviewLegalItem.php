<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Legal requirement / document (CROELegal, legal Excel). */
class ContractReviewLegalItem extends Model
{
    protected $guarded = ['id', 'contract_review_id'];
}
