<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteCustomerContact extends Model
{
    protected $guarded = ['id', 'quote_customer_id'];
}
