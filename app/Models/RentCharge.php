<?php

namespace App\Models;

use App\Enums\ChargeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['lease_id', 'year', 'month', 'due_date', 'amount', 'paid_amount', 'status', 'deferred', 'deferred_amount', 'waived'])]
class RentCharge extends Model
{
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'status' => ChargeStatus::class,
            'deferred' => 'boolean',
            'deferred_amount' => 'decimal:2',
            'waived' => 'boolean',
        ];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function remaining(): string
    {
        return bcsub((string) $this->amount, (string) $this->paid_amount, 2);
    }

    public function refreshSettlement(): void
    {
        $paid = bcadd((string) $this->paid_amount, '0', 2);
        $amount = bcadd((string) $this->amount, '0', 2);

        if (bccomp($paid, '0', 2) <= 0) {
            $this->status = ChargeStatus::Due;
        } elseif (bccomp($paid, $amount, 2) < 0) {
            $this->status = ChargeStatus::Partial;
        } else {
            $this->status = ChargeStatus::Paid;
            $this->deferred = false;
            $this->deferred_amount = 0;
        }
    }
}
