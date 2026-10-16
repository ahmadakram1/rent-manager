<?php

namespace App\Support;

use App\Enums\ChargeStatus;
use App\Models\RentCharge;
use Illuminate\Support\Collection;

class ChargeRows
{
    /**
     * @param  Collection<int, RentCharge>  $charges
     * @return array<int, array<string, mixed>>
     */
    public static function make(Collection $charges, bool $allowDefer = true): array
    {
        return $charges
            ->reject(fn (RentCharge $charge) => $charge->waived && bccomp((string) $charge->paid_amount, '0', 2) <= 0)
            ->map(function (RentCharge $charge) use ($allowDefer) {
                $pendingCheck = $charge->allocations->contains(function ($allocation) {
                    return $allocation->payment?->checks?->contains(
                        fn ($check) => $check->status->awaitsCash()
                    );
                });

                $paid = bcadd((string) $charge->paid_amount, '0', 2);
                $amount = bcadd((string) $charge->amount, '0', 2);
                $collected = bccomp($paid, '0', 2) === 1 || bccomp($charge->remaining(), $amount, 2) === -1;
                $today = now()->timezone('Asia/Dubai')->toDateString();

                return [
                    'id' => $charge->id,
                    'period' => ArabicDate::period((int) $charge->year, (int) $charge->month),
                    'due_date' => $charge->due_date->toDateString(),
                    'amount' => (string) $charge->amount,
                    'paid_amount' => (string) $charge->paid_amount,
                    'remaining' => $charge->waived ? '0.00' : $charge->remaining(),
                    'deferred_amount' => (string) ($charge->deferred_amount ?? '0.00'),
                    'label' => ChargeLabel::for($charge, $pendingCheck),
                    'can_defer' => $allowDefer && ! $charge->waived && $charge->status !== ChargeStatus::Paid && ! $charge->deferred,
                    'deferred' => $charge->deferred,
                    'paid_before_due' => ! $charge->waived && $collected && $charge->due_date->toDateString() > $today,
                ];
            })->values()->all();
    }
}
