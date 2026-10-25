<?php

namespace App\Models;

use App\Enums\LeaseStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['unit_id', 'tenant_id', 'start_date', 'end_date', 'monthly_rent', 'annual_rent', 'payment_count', 'due_day', 'status', 'notes', 'contract_number', 'contract_path', 'clearance_path'])]
class Lease extends Model
{
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'monthly_rent' => 'decimal:2',
            'annual_rent' => 'decimal:2',
            'payment_count' => 'integer',
            'due_day' => 'integer',
            'status' => LeaseStatus::class,
        ];
    }

    /**
     * Still running: not closed, and the end date is today or later.
     *
     * @param  Builder<Lease>  $query
     * @return Builder<Lease>
     */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->where('status', LeaseStatus::Active)
            ->whereDate('end_date', '>=', today()->toDateString());
    }

    public function inForce(): bool
    {
        return $this->status === LeaseStatus::Active
            && $this->end_date->toDateString() >= today()->toDateString();
    }

    public function statusLabel(): string
    {
        return $this->inForce() ? LeaseStatus::Active->label() : LeaseStatus::Ended->label();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(RentCharge::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function reminder(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(LeaseReminder::class);
    }

    public function outstandingAmount(): string
    {
        if ($this->relationLoaded('charges')) {
            $sum = '0.00';
            foreach ($this->charges as $charge) {
                if ($charge->waived) {
                    continue;
                }
                $sum = bcadd($sum, bcsub((string) $charge->amount, (string) $charge->paid_amount, 2), 2);
            }

            return $sum;
        }

        $sum = $this->charges()
            ->where('waived', false)
            ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) as remaining')
            ->value('remaining');

        return bcadd((string) $sum, '0', 2);
    }

    public function overdueAmount(): string
    {
        $today = today()->toDateString();

        if ($this->relationLoaded('charges')) {
            $sum = '0.00';
            foreach ($this->charges as $charge) {
                if ($charge->waived || $charge->due_date->toDateString() >= $today) {
                    continue;
                }
                $sum = bcadd($sum, bcsub((string) $charge->amount, (string) $charge->paid_amount, 2), 2);
            }

            return $sum;
        }

        $sum = $this->charges()
            ->where('waived', false)
            ->where('due_date', '<', $today)
            ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) as remaining')
            ->value('remaining');

        return bcadd((string) $sum, '0', 2);
    }

    public function nextDueDate(): ?string
    {
        $today = today()->toDateString();

        if ($this->relationLoaded('charges')) {
            $charge = $this->charges
                ->filter(fn (RentCharge $charge) => ! $charge->waived
                    && bccomp((string) $charge->paid_amount, (string) $charge->amount, 2) === -1
                    && $charge->due_date->toDateString() >= $today)
                ->sortBy(fn (RentCharge $charge) => $charge->due_date->toDateString())
                ->first();

            return $charge?->due_date?->toDateString();
        }

        $charge = $this->charges()
            ->where('waived', false)
            ->whereColumn('paid_amount', '<', 'amount')
            ->where('due_date', '>=', $today)
            ->orderBy('due_date')
            ->first();

        return $charge?->due_date?->toDateString();
    }
}
