<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Design standard row (CROEDesignStd). */
class ContractReviewDesignStd extends Model
{
    protected $guarded = ['id', 'contract_review_id'];

    protected function casts(): array
    {
        return [
            'valve_style_id' => 'integer',
            'design_std_id' => 'integer',
            'end_con_std_id' => 'integer',
            'f2f_std_id' => 'integer',
        ];
    }
}
