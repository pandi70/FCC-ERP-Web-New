<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'unit', 'prefix', 'next_value', 'padding'])]
class NumberSequence extends Model
{
    protected function casts(): array
    {
        return [
            'unit' => 'integer',
            'next_value' => 'integer',
            'padding' => 'integer',
        ];
    }
}
