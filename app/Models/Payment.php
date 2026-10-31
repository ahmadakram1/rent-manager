<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['lease_id', 'tenant_id', 'unit_id', 'user_id', 'amount', 'method', 'paid_on', 'notes', 'approved_at', 'withdrawn_at'])]
class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'paid_on' => 'date',
            'approved_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public function scopeAwaitingApproval(Builder $query): Builder
    {
        return $query->where('method', PaymentMethod::Cash)->whereNull('approved_at');
    }

    public function awaitsApproval(): bool
    {
        return $this->method === PaymentMethod::Cash && $this->approved_at === null;
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class)->where(function ($query) {
            $query->whereNull('kind')->orWhere('kind', '!=', 'exchange');
        });
    }

    public function check(): HasOne
    {
        return $this->hasOne(Check::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(Check::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }
}
