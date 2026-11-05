<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Quote register entry (CR Rev 4.4, 2.2 Quoteregister). */
class Quote extends Model
{
    use BelongsToUnit, LogsActivity;

    protected $guarded = ['id', 'unit', 'quote_no', 'is_draft', 'days_overdue', 'work_order_id', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'is_draft' => 'boolean', 'epc_tba' => 'boolean', 'epc_na' => 'boolean', 'end_user_tba' => 'boolean',
            'enquiry_date' => 'date', 'enquiry_receipt_date' => 'date', 'due_date' => 'date', 'submission_date' => 'date',
            'expected_order_date' => 'date', 'expected_shipment_date' => 'date', 'npd_due_date' => 'date',
            'total_value' => 'decimal:3', 'exchange_factor' => 'decimal:4', 'expected_margin_pct' => 'decimal:2',
            'certifications' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(QuoteCustomer::class, 'customer_id');
    }

    public function epc(): BelongsTo
    {
        return $this->belongsTo(QuoteCustomer::class, 'epc_id');
    }

    public function endUser(): BelongsTo
    {
        return $this->belongsTo(QuoteCustomer::class, 'end_user_id');
    }

    public function applicationEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'application_engineer_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function paymentTerms(): HasMany
    {
        return $this->hasMany(QuotePaymentTerm::class)->orderBy('id');
    }

    public function seriesQuantities(): HasMany
    {
        return $this->hasMany(QuoteSeriesQuantity::class)->orderBy('id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(QuoteRevision::class)->orderBy('revision_no');
    }

    /** Number shown in lists: the quote number, or "Draft #id" before confirmation. */
    public function displayNo(): string
    {
        return $this->quote_no ?? "Draft #{$this->id}";
    }

    public function totalLineItems(): int
    {
        return (int) $this->valve_line_items + (int) $this->spare_line_items;
    }

    public function totalQty(): int
    {
        return (int) $this->valve_qty + (int) $this->spare_qty;
    }

    /** Days the submission was (or still is) late against the due date. */
    public function computeDaysOverdue(): int
    {
        if ($this->due_date === null) {
            return 0;
        }
        $end = $this->submission_date ?? now()->startOfDay();

        return max(0, (int) $this->due_date->diffInDays($end, false));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        // Quote number, customer / end user name, project, customer enquiry reference (2.2 list search).
        return $term === '' ? $query : $query->where(fn ($q) => $q
            ->where('quote_no', 'like', "%{$term}%")
            ->orWhere('project', 'like', "%{$term}%")
            ->orWhere('customer_enquiry_ref', 'like', "%{$term}%")
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"))
            ->orWhereHas('endUser', fn ($c) => $c->where('name', 'like', "%{$term}%")));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('quotes');
    }
}
