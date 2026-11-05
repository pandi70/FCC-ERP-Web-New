<?php

namespace Modules\Purchase\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** POPartdetails */
class PurchaseOrderLine extends Model
{
    protected $table = 'pur_order_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'supplier_date' => 'date', 'oa_date' => 'date', 'oa_received_on' => 'date', 'date_entered_on' => 'date',
            'qty' => 'decimal:3', 'received_qty' => 'decimal:3', 'unit_value' => 'decimal:4', 'total_value' => 'decimal:2',
            'supplier_date_history' => 'array', 'critical' => 'boolean', 'rm_part_numbers' => 'array', 'weight' => 'decimal:4', 'rate_per_kg' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'order_id');
    }
}
