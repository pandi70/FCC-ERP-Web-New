<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class QuotePaymentTerm extends Model
{
    protected $guarded = ['id', 'quote_id'];

    protected function casts(): array
    {
        return ['payment_term_id' => 'integer', 'percent' => 'decimal:2'];
    }
}
