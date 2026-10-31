<?php

namespace App\Services;

use App\Enums\CheckStatus;
use App\Enums\PaymentMethod;
use App\Models\Check;
use App\Models\CheckSettlement;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\ServiceContract;
use App\Models\Unit;

class IncomeService
{
    /** @var array<int, int>|null */
    private ?array $onlyIds = null;

    /**
     * @param  array<int, int>|null  $propertyIds
     */
    public function limitTo(?array $propertyIds): self
    {
        $this->onlyIds = $propertyIds;

        return $this;
    }

    public function between(string $start, string $end, ?int $propertyId = null, ?int $unitId = null): string
    {
        // Cash payments, deposited checks, and a one-shot cash-instead check (its face amount on settled_on).
        // Partial cash-instead slices are summed from check_settlements, each on its own date.
        // A check that already has slices is not summed again by its face amount.
        // Exchange receipts are never added here.
        $cash = Payment::query()
            ->where('method', PaymentMethod::Cash)
            ->whereNotNull('approved_at')
            ->where('paid_on', '>=', $start)
            ->where('paid_on', '<=', $end)
            ->tap(fn ($query) => $this->limitPayments($query, $propertyId, $unitId))
            ->sum('amount');

        $deposited = Check::query()
            ->where('status', CheckStatus::Deposited)
            ->where('settled_on', '>=', $start)
            ->where('settled_on', '<=', $end)
            ->tap(fn ($query) => $this->limitChecks($query, $propertyId, $unitId))
            ->sum('amount');

        $wholeExchanges = Check::query()
            ->where('status', CheckStatus::CashedInstead)
            ->whereDoesntHave('settlements')
            ->where('settled_on', '>=', $start)
            ->where('settled_on', '<=', $end)
            ->tap(fn ($query) => $this->limitChecks($query, $propertyId, $unitId))
            ->sum('amount');

        $slices = CheckSettlement::query()
            ->where('settled_on', '>=', $start)
            ->where('settled_on', '<=', $end)
            ->whereHas('check', function ($query) use ($propertyId, $unitId) {
                $query->whereIn('status', [CheckStatus::Partial, CheckStatus::CashedInstead]);
                $this->limitChecks($query, $propertyId, $unitId);
            })
            ->sum('amount');

        $total = bcadd((string) $cash, (string) $deposited, 2);
        $total = bcadd($total, (string) $wholeExchanges, 2);

        return bcadd($total, (string) $slices, 2);
    }

    public function pendingChecks(?int $propertyId = null, ?int $unitId = null): string
    {
        $pending = Check::query()
            ->where('status', CheckStatus::Pending)
            ->tap(fn ($query) => $this->limitChecks($query, $propertyId, $unitId))
            ->sum('amount');

        $partial = Check::query()
            ->where('status', CheckStatus::Partial)
            ->with('settlements')
            ->tap(fn ($query) => $this->limitChecks($query, $propertyId, $unitId))
            ->get()
            ->reduce(fn (string $sum, Check $check) => bcadd($sum, $check->remainingAmount(), 2), '0.00');

        return bcadd(bcadd((string) $pending, '0', 2), $partial, 2);
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, count: int}
     */
    public function pendingCheckRows(?int $propertyId = null, ?int $unitId = null): array
    {
        $query = Check::query()
            ->with(['payment.tenant', 'payment.unit', 'settlements'])
            ->whereIn('status', [CheckStatus::Pending, CheckStatus::Partial])
            ->tap(fn ($inner) => $this->limitChecks($inner, $propertyId, $unitId))
            ->orderBy('due_on');

        $count = (clone $query)->count();
        $rows = (clone $query)->limit(8)->get()->map(fn (Check $check) => [
            'id' => $check->id,
            'number' => $check->number,
            'tenant' => $check->payment->tenant->name,
            'due_on' => $check->due_on->toDateString(),
            'amount' => $check->remainingAmount(),
            'paid' => $check->settledAmount(),
            'partial' => $check->status === CheckStatus::Partial,
            'ready' => $check->status === CheckStatus::Partial || $check->due_on->lte(today()),
        ])->all();

        return ['rows' => $rows, 'count' => $count];
    }

    public function expensesBetween(string $start, string $end, ?int $propertyId = null, ?int $unitId = null): string
    {
        $property = $unitId ? $this->propertyScope(null, $unitId) : $propertyId;
        $sum = Expense::query()
            ->where('spent_on', '>=', $start)
            ->where('spent_on', '<=', $end)
            ->when($unitId, fn ($query) => $query->where('unit_id', $unitId))
            ->when($property, fn ($query) => $query->where('property_id', $property))
            ->when($this->onlyList(), fn ($query, $ids) => $query->whereIn('property_id', $ids))
            ->sum('amount');

        return bcadd((string) $sum, '0', 2);
    }

    public function servicesBetween(string $start, string $end, ?int $propertyId = null, ?int $unitId = null): string
    {
        if ($unitId) {
            return '0.00';
        }

        $from = $start;
        $to = $end;
        $sum = ServiceContract::query()
            ->where('payment_settled', true)
            ->where(function ($query) use ($from, $to) {
                $query->where(function ($inner) use ($from, $to) {
                    $inner->whereNotNull('payment_due_on')
                        ->where('payment_due_on', '>=', $from)
                        ->where('payment_due_on', '<=', $to);
                })->orWhere(function ($inner) use ($from, $to) {
                    $inner->whereNull('payment_due_on')
                        ->where('start_date', '>=', $from)
                        ->where('start_date', '<=', $to);
                });
            })
            ->when($this->propertyScope($propertyId, $unitId), fn ($query, $id) => $query->where('property_id', $id))
            ->when($this->onlyList(), fn ($query, $ids) => $query->whereIn('property_id', $ids))
            ->sum('annual_fee');

        return bcadd((string) $sum, '0', 2);
    }

    /** @var array<int, int|null> */
    private array $unitProperty = [];

    private function propertyScope(?int $propertyId, ?int $unitId): ?int
    {
        if (! $unitId) {
            return $propertyId;
        }

        if (! array_key_exists($unitId, $this->unitProperty)) {
            $found = Unit::query()->whereKey($unitId)->value('property_id');
            $this->unitProperty[$unitId] = $found === null ? null : (int) $found;
        }

        return $this->unitProperty[$unitId];
    }

    /**
     * @return array<int, int>|null
     */
    private function onlyList(): ?array
    {
        if ($this->onlyIds === null) {
            return null;
        }

        return $this->onlyIds === [] ? [0] : $this->onlyIds;
    }

    private function limitPayments($query, ?int $propertyId, ?int $unitId): void
    {
        if ($unitId) {
            $query->where('unit_id', $unitId);
        } elseif ($propertyId) {
            $query->whereHas('unit', fn ($unit) => $unit->where('property_id', $propertyId));
        }

        $ids = $this->onlyList();
        if ($ids !== null) {
            $query->whereHas('unit', fn ($unit) => $unit->whereIn('property_id', $ids));
        }
    }

    private function limitChecks($query, ?int $propertyId, ?int $unitId): void
    {
        if ($unitId) {
            $query->whereHas('payment', fn ($payment) => $payment->where('unit_id', $unitId));
        } elseif ($propertyId) {
            $query->whereHas(
                'payment',
                fn ($payment) => $payment->whereHas('unit', fn ($unit) => $unit->where('property_id', $propertyId)),
            );
        }

        $ids = $this->onlyList();
        if ($ids !== null) {
            $query->whereHas('payment.unit', fn ($unit) => $unit->whereIn('property_id', $ids));
        }
    }
}
