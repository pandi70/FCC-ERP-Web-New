<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Contract review of one work order (CR Rev 4.4, 2.4).
 *
 *   new ──generate serial numbers──▶ draft ──complete──▶ completed ──approve──▶ approved
 *                                      ▲                    │ return for rework      │ amend
 *                                      └────────────────────┴────────────────────────┘
 * The working rows are edited while in draft; each approval stores a full snapshot
 * in contract_review_revisions (the released copy and its history).
 */
class ContractReview extends Model
{
    use LogsActivity;

    public const NEW = 'new';

    public const DRAFT = 'draft';

    public const COMPLETED = 'completed';

    public const APPROVED = 'approved';

    /** Columns users edit on the review tabs. */
    public const EDITABLE = [
        'cr_date', 'gad_template', 'gad_views_id', 'legal_flags', 'legalisation_id', 'legal_notes',
        'ld_supply_limit', 'ld_doc_limit', 'ld_supply_undelivered', 'ld_supply_full_order', 'ld_doc_undelivered', 'ld_doc_full_order',
        'payment_terms_id', 'credit_terms_id', 'payment_risk_id', 'credit_block_id', 'retention_payment_id', 'warranty_id',
        'advance_bg_id', 'advance_bg_expiry', 'performance_bg_id', 'performance_bg_expiry', 'cpbg_id', 'cpbg_expiry',
        'price_basis_id', 'price_basis_location', 'delivery_terms_id', 'delivery_terms_location',
        'packing_forwarding_id', 'packing_forwarding_value', 'insurance_id', 'freight_id', 'freight_value', 'freight_forwarder',
        'final_destination', 'port_of_discharge', 'partial_shipment_id', 'no_of_shipments', 'shipping_invoice_id',
        'cert_of_origin_id', 'collection_note_id', 'delivery_note_pod_id', 'packing_preservation_id', 'fumigation_id',
        'made_in_india_id', 'commissioning_spares_id', 'installation_supervision_id', 'site_location_id',
        'notify_party_id', 'agent_id', 'bill_to_id', 'bill_to_attention', 'sold_to_id', 'sold_to_attention',
        'commercial_notes', 'shipping_notes',
    ];

    protected $guarded = ['id', 'work_order_id', 'stage', 'rework', 'rework_reason', 'issue_no', 'completed_by', 'completed_at',
        'completion_remarks', 'approved_by', 'approved_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'cr_date' => 'date', 'advance_bg_expiry' => 'date', 'performance_bg_expiry' => 'date', 'cpbg_expiry' => 'date',
            'completed_at' => 'datetime', 'approved_at' => 'datetime', 'rework' => 'boolean',
            'changed_sections' => 'array', 'legal_flags' => 'array',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function designStds(): HasMany
    {
        return $this->hasMany(ContractReviewDesignStd::class)->orderBy('id');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(ContractReviewRequirement::class)->orderBy('id');
    }

    public function csp(): HasMany
    {
        return $this->hasMany(ContractReviewCsp::class)->orderBy('id');
    }

    public function legalItems(): HasMany
    {
        return $this->hasMany(ContractReviewLegalItem::class)->orderBy('id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ContractReviewMilestone::class)->orderBy('id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(ContractReviewCharge::class)->orderBy('id');
    }

    public function shipTo(): HasMany
    {
        return $this->hasMany(ContractReviewShipTo::class)->orderBy('code');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ContractReviewDocument::class)->orderBy('id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ContractReviewRevision::class)->orderByDesc('issue_no');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->stage, [self::NEW, self::DRAFT], true);
    }

    public function nextIssueNo(): int
    {
        return $this->issue_no + 1;
    }

    /** Approval due date (CR complete + allowed days). */
    public function approvalDue(): ?CarbonInterface
    {
        return $this->completed_at?->copy()->addDays((int) config('fcc_sales.cr_approval_days', 2));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['created_at', 'updated_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('contract_reviews');
    }
}
