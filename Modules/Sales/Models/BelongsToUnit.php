<?php

namespace Modules\Sales\Models;

use App\Support\UnitContext;
use Illuminate\Database\Eloquent\Builder;

/** Documents belong to the unit they were created in; lists show the user's current unit. */
trait BelongsToUnit
{
    public function scopeInCurrentUnit(Builder $query): Builder
    {
        return $query->where($this->getTable().'.unit', app(UnitContext::class)->id());
    }
}
