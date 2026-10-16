<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'property_id',
    'title',
    'provider_name',
    'start_date',
    'end_date',
    'annual_fee',
    'payment_due_on',
    'payment_settled',
    'notes',
    'file_path',
    'file_name',
])]
class ServiceContract extends Model
{
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'annual_fee' => 'decimal:2',
            'payment_due_on' => 'date',
            'payment_settled' => 'boolean',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
