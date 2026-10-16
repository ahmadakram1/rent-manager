<?php

namespace App\Models;

use App\Enums\CheckStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['payment_id', 'number', 'bank', 'amount', 'due_on', 'status', 'settled_on', 'notes'])]
class Check extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_on' => 'date',
            'status' => CheckStatus::class,
            'settled_on' => 'date',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(CheckSettlement::class);
    }

    public function faceAmount(): string
    {
        $amount = $this->amount ?? $this->payment?->amount ?? '0';

        return bcadd((string) $amount, '0', 2);
    }

    public function settledAmount(): string
    {
        if ($this->relationLoaded('settlements')) {
            $sum = '0.00';
            foreach ($this->settlements as $row) {
                $sum = bcadd($sum, (string) $row->amount, 2);
            }

            return $sum;
        }

        return bcadd((string) $this->settlements()->sum('amount'), '0', 2);
    }

    public function remainingAmount(): string
    {
        $left = bcsub($this->faceAmount(), $this->settledAmount(), 2);

        return bccomp($left, '0', 2) === -1 ? '0.00' : $left;
    }
}
