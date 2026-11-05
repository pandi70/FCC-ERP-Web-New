<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Services\LookupService;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['list', 'legacy_id', 'name', 'sort_order', 'is_active', 'meta'])]
class LookupValue extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'legacy_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Dropdowns read lists from cache; refresh the list whenever a value changes.
        $forget = fn (LookupValue $value) => app(LookupService::class)->forget($value->list);
        static::saved($forget);
        static::deleted($forget);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('lookups');
    }
}
