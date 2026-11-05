<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Reference document revision control (CROEDocControl). */
class ContractReviewDocument extends Model
{
    protected $guarded = ['id', 'contract_review_id'];

    protected function casts(): array
    {
        return [
            'doc_desc_id' => 'integer',
            'originator_id' => 'integer',
            'issue_no' => 'integer',
            'issue_date' => 'date',
            'active' => 'boolean',
        ];
    }
}
