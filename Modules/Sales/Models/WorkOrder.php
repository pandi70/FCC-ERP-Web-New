<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Core\Models\Customer;
use Modules\Sales\Support\Money;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Work order, created by the order acknowledgement (CR Rev 4.4, 2.3 Woack + WOMaster).
 * Its serial numbers (lines) are generated in the contract review.
 */
class WorkOrder extends Model
{
    use BelongsToUnit, LogsActivity;

    protected $guarded = ['id', 'unit', 'wo_no', 'issue_no', 'quote_id', 'cancelled_by', 'cancelled_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'wo_date' => 'date', 'issue_date' => 'date', 'loi_date' => 'date', 'customer_po_date' => 'date',
            'po_receipt_date' => 'date', 'customer_delivery_date' => 'date', 'cancelled_at' => 'datetime',
            'exchange_factor' => 'decimal:4', 'total_value' => 'decimal:2',
            'service_inhouse' => 'boolean', 'service_supplied_by_fcc' => 'boolean', 'service_bom_required' => 'boolean',
            'scrap_order' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function endUser(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'end_user_id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function appEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'app_engineer_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(WorkOrderLine::class)->orderBy('item_no')->orderBy('unit_no');
    }

    public function poHistory(): HasMany
    {
        return $this->hasMany(WorkOrderPoHistory::class)->orderByDesc('id');
    }

    public function contractReview(): HasOne
    {
        return $this->hasOne(ContractReview::class);
    }

    /**
     * Number part of the WO number (YY + running number, without the WO type code),
     * used in valve serial numbers: 260101EX -> 260101 (CR Rev 4.4 specsheetvalues: YYXXXX-AAA-BBB).
     */
    public function serialBase(): string
    {
        return preg_match('/^\d+/', $this->wo_no, $m) ? $m[0] : $this->wo_no;
    }

    /** Where the order is in the flow, for lists. */
    public function stage(): string
    {
        $cr = $this->contractReview;
        if ($this->status === 'cancelled') {
            return 'Cancelled';
        }
        if ($cr === null || $cr->stage === ContractReview::NEW) {
            return 'OA done, CR not started';
        }

        return match (true) {
            $cr->stage === ContractReview::APPROVED => "CR approved · issue {$cr->issue_no}",
            $cr->stage === ContractReview::COMPLETED => 'CR complete, awaiting approval',
            $cr->rework => 'CR returned for rework',
            $cr->issue_no > 0 => "CR amendment (issue {$cr->issue_no} approved)",
            default => 'CR draft',
        };
    }

    /** Serial-number value: sum of lines, or the OA value before serials exist. */
    public function linesValue(): string
    {
        return Money::sum($this->lines->map(fn (WorkOrderLine $l) => $l->lineValue())->all());
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        // WO number / customer name / LOI number (2.3 list search), plus PO number and project.
        return $term === '' ? $query : $query->where(fn ($q) => $q
            ->where('wo_no', 'like', "%{$term}%")
            ->orWhere('loi_no', 'like', "%{$term}%")
            ->orWhere('customer_po_no', 'like', "%{$term}%")
            ->orWhere('project', 'like', "%{$term}%")
            ->orWhereHas('customer', fn ($c) => $c->where('company_name', 'like', "%{$term}%")));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('work_orders');
    }
}
