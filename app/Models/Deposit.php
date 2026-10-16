<?php

namespace App\Models;

use App\Enums\DepositCheckStatus;
use App\Enums\DepositStatus;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['tenant_id', 'unit_id', 'lease_id', 'amount', 'returned_amount', 'method', 'paid_on', 'status', 'returned_on', 'notes'])]
class Deposit extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'returned_amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'paid_on' => 'date',
            'returned_on' => 'date',
            'status' => DepositStatus::class,
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(DepositCheck::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class)->where('kind', 'deposit');
    }

    public function heldAmount(): string
    {
        return bcsub((string) $this->amount, (string) $this->returned_amount, 2);
    }

    public function isOpen(): bool
    {
        return bccomp($this->heldAmount(), '0.00', 2) === 1;
    }

    public function card(): array
    {
        $this->loadMissing('checks', 'receipts');
        $inbound = $this->receipts->first(fn (Receipt $receipt) => $receipt->kind !== 'refund');

        return [
            'id' => $this->id,
            'amount' => (string) $this->amount,
            'returned_amount' => (string) $this->returned_amount,
            'held' => $this->heldAmount(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'method_label' => $this->method->label(),
            'paid_on' => $this->paid_on->toDateString(),
            'returned_on' => $this->returned_on?->toDateString(),
            'open' => $this->isOpen(),
            'receipt_id' => $inbound?->id,
            'receipt_number' => $inbound?->formattedNumber(),
            'refunds' => $this->receipts
                ->where('kind', 'refund')
                ->map(fn (Receipt $receipt) => [
                    'id' => $receipt->id,
                    'number' => $receipt->formattedNumber(),
                    'amount' => (string) $receipt->amount,
                ])->values(),
            'checks' => $this->checks->map(fn (DepositCheck $check) => [
                'id' => $check->id,
                'number' => $check->number,
                'bank' => $check->bank,
                'amount' => (string) $check->amount,
                'due_on' => $check->due_on->toDateString(),
                'status' => $check->status->value,
                'status_label' => $check->status->label(),
                'ready' => $check->status === DepositCheckStatus::Pending && $check->due_on->lte(today()),
                'pending' => $check->status === DepositCheckStatus::Pending,
            ])->values(),
        ];
    }
}
