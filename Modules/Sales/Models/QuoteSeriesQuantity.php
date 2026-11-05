<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteSeriesQuantity extends Model
{
    protected $guarded = ['id', 'quote_id'];

    protected function casts(): array
    {
        return ['series_id' => 'integer', 'quantity' => 'integer'];
    }
}
