<?php

namespace Modules\Purchase\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Supplier price and lead time for one part number (desktop VenInvPartMaster). */
class SupplierPrice extends Model
{
    protected $table = 'pur_supplier_prices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'quote_date' => 'date', 'valid_till' => 'date', 'unit_price' => 'decimal:4',
            'mc_price' => 'decimal:4', 'hss_price' => 'decimal:4', 'rate_per_kg' => 'decimal:4', 'weight' => 'decimal:4'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
