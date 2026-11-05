<?php

namespace Modules\Purchase\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** Supplier (desktop SupplierMaster: VendorMaster, Vendorotherdetails, VendorBankMaster, Pur_SupplierMOV). */
class Supplier extends Model
{
    use LogsActivity;

    protected $table = 'pur_suppliers';

    protected $guarded = ['id', 'code', 'created_by_code'];

    protected function casts(): array
    {
        return [
            'is_approved' => 'boolean', 'is_inactive' => 'boolean', 'end_user_details_required' => 'boolean',
            'last_audit_date' => 'date', 'min_order_value' => 'decimal:2', 'cgst' => 'decimal:2', 'sgst' => 'decimal:2', 'igst' => 'decimal:2',
            'extra' => 'array',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class)->orderBy('id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(SupplierPrice::class);
    }

    /**
     * Why a PO cannot be placed with this supplier, or null when it can. Like the desktop, only an
     * inactive, holiday-list or block-listed supplier stops a PO; "approved supplier" is information
     * (in the old data no supplier carries it, yet all of them have POs).
     */
    public function orderBlock(): ?string
    {
        return $this->is_inactive || $this->status !== 'active'
            ? 'Supplier status is inactive, holiday list or block list. Kindly check with the supplier master.'
            : null;
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        return $term === '' ? $query : $query->where(fn ($q) => $q->where('code', 'like', "%{$term}%")
            ->orWhere('name', 'like', "%{$term}%")->orWhere('city', 'like', "%{$term}%")->orWhere('gst_no', 'like', "%{$term}%"));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'status', 'is_approved', 'is_inactive', 'classification', 'gst_no'])->logOnlyDirty();
    }
}
