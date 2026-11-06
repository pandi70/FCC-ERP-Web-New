<?php

namespace Modules\Stores\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** GRNPartDetails */
class GrnLine extends Model
{
    protected $table = 'str_grn_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['qty_received' => 'decimal:3', 'qty_accepted' => 'decimal:3', 'qty_quarantine' => 'decimal:3', 'qty_quarantine_accepted' => 'decimal:3',
            'qty_conditional' => 'decimal:3', 'qty_rework' => 'decimal:3', 'qty_rejected' => 'decimal:3', 'qty_scrap' => 'decimal:3', 'qty_nrdc' => 'decimal:3',
            'unit_value' => 'decimal:4', 'tax_unit_value' => 'decimal:4', 'weight' => 'decimal:4'];
    }

    public function grn(): BelongsTo
    {
        return $this->belongsTo(Grn::class, 'grn_id');
    }

    /** Goods that went into stock. */
    public function stockedQty(): float
    {
        return (float) $this->qty_accepted + (float) $this->qty_quarantine_accepted + (float) $this->qty_conditional;
    }
}
