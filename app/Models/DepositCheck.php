<?php

namespace App\Models;

use App\Enums\DepositCheckStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['deposit_id', 'number', 'bank', 'amount', 'due_on', 'status', 'settled_on'])]
class DepositCheck extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_on' => 'date',
            'settled_on' => 'date',
            'status' => DepositCheckStatus::class,
        ];
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class);
    }
}
