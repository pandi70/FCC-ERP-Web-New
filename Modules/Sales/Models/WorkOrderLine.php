<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sales\Support\Money;

/** One serial number of a work order (WoDetails, pricing from WOAddDetails). */
class WorkOrderLine extends Model
{
    protected $guarded = ['id', 'work_order_id', 'item_no', 'unit_no', 'serial_no', 'kind', 'rel_cr_issue'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'discount_pct' => 'decimal:2', 'csp' => 'boolean',
            'lp_total' => 'decimal:2', 'lp_factor' => 'decimal:4', 'discount_from_lp' => 'decimal:2',
            'markup_bo_pct' => 'decimal:2', 'markup_mfg_pct' => 'decimal:2', 'agency_commission_pct' => 'decimal:2',
            'requested_delivery_date' => 'date', 'ack_delivery_date' => 'date', 'cdd' => 'date', 'exworks_date' => 'date',
            'spec' => 'array', 'valve_with_spares' => 'boolean', 'markup_cost_bo' => 'decimal:2', 'markup_cost_mfg' => 'decimal:2',
            'exworks_unpacked' => 'decimal:2', 'exp_gross_margin' => 'decimal:2',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function lineValue(): string
    {
        return Money::lineValue((string) $this->quantity, (string) $this->unit_price, (string) $this->discount_pct);
    }
}
