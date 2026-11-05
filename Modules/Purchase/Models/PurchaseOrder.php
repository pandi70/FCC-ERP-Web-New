<?php

namespace Modules\Purchase\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sales\Models\BelongsToUnit;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Purchase order (desktop "Purchase Order": POMaster + PONotes + Pur_POApprovalStatus).
 *
 *   placed: requested --approve--> approved --send--> sent
 *   modify while requested; amend once approved (new PO no. with -01 ..., approval again,
 *   and this one becomes "amended")
 */
class PurchaseOrder extends Model
{
    use BelongsToUnit, LogsActivity;

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const SENT = 'sent';

    protected $table = 'pur_orders';

    protected $guarded = ['id', 'unit', 'po_no', 'base_no', 'amendment_no', 'status', 'approval_status', 'total_value',
        'created_by', 'approved_by', 'approved_at', 'sent_by', 'sent_at', 'created_by_code'];

    protected function casts(): array
    {
        return [
            'po_date' => 'date', 'amended_on' => 'date', 'quote_date' => 'date', 'approved_at' => 'datetime', 'sent_at' => 'datetime',
            'cgst' => 'decimal:2', 'sgst' => 'decimal:2', 'igst' => 'decimal:2', 'tcs' => 'decimal:3',
            'freight_value' => 'decimal:2', 'packing_value' => 'decimal:2', 'total_value' => 'decimal:2',
            'development' => 'boolean', 'sample_order' => 'boolean', 'new_product_development' => 'boolean', 'premium_po' => 'boolean', 'direct_p_part' => 'boolean',
            'extra' => 'array', 'amend_flags' => 'array',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'order_id')->orderBy('line_no');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function typeLabel(): string
    {
        return config("fcc_purchase.po_types.{$this->po_type}.0", (string) $this->po_type);
    }

    /** Changes are allowed until the PO is approved; after that it is amended. */
    public function editable(): bool
    {
        return $this->status === 'open' && $this->approval_status === self::REQUESTED;
    }

    public function amendable(): bool
    {
        return $this->status === 'open' && in_array($this->approval_status, [self::APPROVED, self::SENT], true);
    }

    /** Tax on the PO value: CGST + SGST or IGST, then TCS. @return array{cgst: float, sgst: float, igst: float, tcs: float, grand: float} */
    public function taxes(): array
    {
        $base = (float) $this->total_value;
        $cgst = round($base * (float) $this->cgst / 100, 2);
        $sgst = round($base * (float) $this->sgst / 100, 2);
        $igst = round($base * (float) $this->igst / 100, 2);
        $tcs = round(($base + $cgst + $sgst + $igst) * (float) $this->tcs / 100, 2);

        return ['cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'tcs' => $tcs, 'grand' => round($base + $cgst + $sgst + $igst + $tcs, 2)];
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        return $term === '' ? $query : $query->where(fn ($q) => $q->where('po_no', 'like', "%{$term}%")->orWhere('quote_ref', 'like', "%{$term}%")
            ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
            ->orWhereHas('lines', fn ($l) => $l->where('part_number', 'like', "%{$term}%")));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['po_no', 'status', 'approval_status', 'total_value'])->logOnlyDirty();
    }
}
