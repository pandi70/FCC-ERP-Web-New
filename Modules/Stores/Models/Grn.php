<?php

namespace Modules\Stores\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Purchase\Models\PurchaseOrder;
use Modules\Purchase\Models\Supplier;
use Modules\Sales\Models\BelongsToUnit;

/** GRNMaster */
class Grn extends Model
{
    use BelongsToUnit;

    public const AWAITING_QA = 0;

    public const QA_DONE = 1;

    protected $table = 'str_grns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['grn_date' => 'date', 'po_date' => 'date', 'invoice_date' => 'date', 'gate_date' => 'date', 'qa_date' => 'date', 'bill_date' => 'date',
            'bill_pass_date' => 'date', 'total_value' => 'decimal:2', 'exchange_rate' => 'decimal:4', 'extra' => 'array'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GrnLine::class, 'grn_id')->orderBy('line_no');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function statusLabel(): string
    {
        return config('fcc_stores.grn_statuses')[$this->status] ?? (string) $this->status;
    }
}
