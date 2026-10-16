<?php

namespace App\Support;

use App\Models\RentCharge;
use Illuminate\Support\Collection;

class LeaseBalances
{
    /**
     * Remaining, overdue, and the next due date for many leases in three queries.
     *
     * @param  Collection<int, mixed>|array<int, mixed>  $leaseIds
     * @return array<int, array{remaining: string, overdue: string, next_due: ?string}>
     */
    public static function for(Collection|array $leaseIds): array
    {
        $ids = collect($leaseIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $today = today()->toDateString();
        $remaining = self::totals($ids);
        $overdue = self::totals($ids, $today);
        $next = RentCharge::query()
            ->whereIn('lease_id', $ids)
            ->where('waived', false)
            ->whereColumn('paid_amount', '<', 'amount')
            ->where('due_date', '>=', $today)
            ->groupBy('lease_id')
            ->selectRaw('lease_id, MIN(due_date) as next_due')
            ->pluck('next_due', 'lease_id');

        $rows = [];
        foreach ($ids as $id) {
            $due = $next[$id] ?? $next[(string) $id] ?? null;
            $rows[$id] = [
                'remaining' => self::money($remaining, $id),
                'overdue' => self::money($overdue, $id),
                'next_due' => $due ? substr((string) $due, 0, 10) : null,
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return Collection<int|string, mixed>
     */
    private static function totals(Collection $ids, ?string $before = null): Collection
    {
        return RentCharge::query()
            ->whereIn('lease_id', $ids)
            ->where('waived', false)
            ->when($before, fn ($query) => $query->where('due_date', '<', $before))
            ->groupBy('lease_id')
            ->selectRaw('lease_id, COALESCE(SUM(amount - paid_amount), 0) as total')
            ->pluck('total', 'lease_id');
    }

    /**
     * @param  Collection<int|string, mixed>  $totals
     */
    private static function money(Collection $totals, int $id): string
    {
        $value = $totals[$id] ?? $totals[(string) $id] ?? 0;

        return bcadd((string) $value, '0', 2);
    }
}
