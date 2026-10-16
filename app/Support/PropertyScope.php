<?php

namespace App\Support;

use App\Models\Check;
use App\Models\Deposit;
use App\Models\DepositCheck;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Receipt;
use App\Models\ServiceContract;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PropertyScope
{
    /**
     * Null means the user sees every property. An array is the allow-list.
     *
     * @return array<int, int>|null
     */
    public static function ids(?User $user = null): ?array
    {
        $user ??= auth()->user();

        if ($user === null || $user->is_admin) {
            return null;
        }

        return $user->assignedPropertyIds();
    }

    public static function allowsProperty(?int $propertyId, ?User $user = null): bool
    {
        if ($propertyId === null || $propertyId < 1) {
            return false;
        }

        $ids = self::ids($user);

        return $ids === null || in_array($propertyId, $ids, true);
    }

    public static function authorizeProperty(?int $propertyId, ?User $user = null): void
    {
        abort_unless(self::allowsProperty($propertyId, $user), 403);
    }

    public static function requested(?int $propertyId): ?int
    {
        if (! self::allowsProperty($propertyId)) {
            return null;
        }

        return Property::query()->whereKey($propertyId)->exists() ? $propertyId : null;
    }

    public static function authorizeUnit(Unit $unit): void
    {
        self::authorizeProperty((int) $unit->property_id);
    }

    public static function authorizeLease(Lease $lease): void
    {
        $lease->loadMissing('unit');
        self::authorizeProperty($lease->unit?->property_id);
    }

    public static function authorizeCheck(Check $check): void
    {
        $check->loadMissing('payment.unit');
        self::authorizeProperty($check->payment?->unit?->property_id);
    }

    public static function authorizeReceipt(Receipt $receipt): void
    {
        $receipt->loadMissing(['payment.unit', 'deposit.unit']);
        $propertyId = $receipt->payment?->unit?->property_id ?? $receipt->deposit?->unit?->property_id;
        self::authorizeProperty($propertyId === null ? null : (int) $propertyId);
    }

    public static function authorizeExpense(Expense $expense): void
    {
        self::authorizeProperty((int) $expense->property_id);
    }

    public static function authorizeService(ServiceContract $contract): void
    {
        self::authorizeProperty((int) $contract->property_id);
    }

    public static function authorizeDeposit(Deposit $deposit): void
    {
        $deposit->loadMissing('unit');
        self::authorizeProperty($deposit->unit?->property_id);
    }

    public static function authorizeDepositCheck(DepositCheck $check): void
    {
        $check->loadMissing('deposit.unit');
        self::authorizeProperty($check->deposit?->unit?->property_id);
    }

    public static function authorizeTenant(Tenant $tenant): void
    {
        if (self::ids() === null) {
            return;
        }

        if (! $tenant->leases()->exists()) {
            return;
        }

        $allowed = $tenant->leases()
            ->whereHas('unit', fn (Builder $unit) => $unit->whereIn('property_id', self::list()))
            ->exists();

        abort_unless($allowed, 403);
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function properties(Builder $query, string $column = 'id'): Builder
    {
        $ids = self::list();

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function units(Builder $query, string $column = 'property_id'): Builder
    {
        return self::properties($query, $column);
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function leases(Builder $query): Builder
    {
        $ids = self::list();

        return $ids === null
            ? $query
            : $query->whereHas('unit', fn (Builder $unit) => $unit->whereIn('property_id', $ids));
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function charges(Builder $query): Builder
    {
        $ids = self::list();

        return $ids === null
            ? $query
            : $query->whereHas('lease.unit', fn (Builder $unit) => $unit->whereIn('property_id', $ids));
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function checks(Builder $query): Builder
    {
        $ids = self::list();

        return $ids === null
            ? $query
            : $query->whereHas('payment.unit', fn (Builder $unit) => $unit->whereIn('property_id', $ids));
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function receipts(Builder $query): Builder
    {
        $ids = self::list();

        if ($ids === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($ids) {
            $inner->whereHas('payment.unit', fn (Builder $unit) => $unit->whereIn('property_id', $ids))
                ->orWhereHas('deposit.unit', fn (Builder $unit) => $unit->whereIn('property_id', $ids));
        });
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public static function tenants(Builder $query): Builder
    {
        $ids = self::list();

        return $ids === null
            ? $query
            : $query->whereHas('leases.unit', fn (Builder $unit) => $unit->whereIn('property_id', $ids));
    }

    /**
     * @return array<int, int>|null
     */
    private static function list(): ?array
    {
        $ids = self::ids();

        if ($ids === null) {
            return null;
        }

        return $ids === [] ? [0] : $ids;
    }
}
