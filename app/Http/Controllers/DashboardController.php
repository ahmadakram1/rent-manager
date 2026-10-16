<?php

namespace App\Http\Controllers;

use App\Models\Check;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\ServiceContract;
use App\Models\Unit;
use App\Models\User;
use App\Services\AlertService;
use App\Services\IncomeService;
use App\Support\ArabicDate;
use App\Support\PropertyScope;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(IncomeService $income, AlertService $alerts): Response|RedirectResponse
    {
        $user = request()->user();

        if ($user && ! $user->allows('dashboard')) {
            return redirect($user->homePath());
        }

        $scope = PropertyScope::ids($user);
        $income->limitTo($scope);
        $alerts->limitTo($scope);

        $propertyId = PropertyScope::requested(request()->integer('property') ?: null);

        $units = $propertyId
            ? PropertyScope::units(Unit::query())->where('property_id', $propertyId)->orderBy('label')->get(['id', 'label'])
            : collect();
        $unitId = request()->integer('unit') ?: null;
        if ($unitId && ! $units->contains(fn (Unit $unit) => $unit->id === $unitId)) {
            $unitId = null;
        }

        $today = now()->timezone('Asia/Dubai')->startOfDay();
        $currentYear = (int) $today->year;
        $currentMonth = (int) $today->month;
        $years = $this->years($currentYear);
        $year = request()->integer('year') ?: $currentYear;
        if (! in_array($year, $years, true)) {
            $year = $currentYear;
        }

        $fromMonth = request()->integer('from') ?: $currentMonth;
        $toMonth = request()->integer('to') ?: $currentMonth;
        if ($fromMonth < 1 || $fromMonth > 12) {
            $fromMonth = $currentMonth;
        }
        if ($toMonth < 1 || $toMonth > 12) {
            $toMonth = $currentMonth;
        }
        if ($fromMonth > $toMonth) {
            [$fromMonth, $toMonth] = [$toMonth, $fromMonth];
        }

        $monthStart = Carbon::create($year, $fromMonth, 1, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $monthEnd = Carbon::create($year, $toMonth, 1, 0, 0, 0, 'Asia/Dubai')->endOfMonth()->toDateString();
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $yearEnd = Carbon::create($year, 12, 31, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $monthIncome = $income->between($monthStart, $monthEnd, $propertyId, $unitId);
        $yearIncome = $income->between($yearStart, $yearEnd, $propertyId, $unitId);
        $monthExpenses = $income->expensesBetween($monthStart, $monthEnd, $propertyId, $unitId);
        $yearExpenses = $income->expensesBetween($yearStart, $yearEnd, $propertyId, $unitId);
        $monthServices = $income->servicesBetween($monthStart, $monthEnd, $propertyId, $unitId);
        $yearServices = $income->servicesBetween($yearStart, $yearEnd, $propertyId, $unitId);
        $fromName = ArabicDate::month($fromMonth);
        $toName = ArabicDate::month($toMonth);

        return Inertia::render('Dashboard', [
            'month_income' => $monthIncome,
            'year_income' => $yearIncome,
            'month_expenses' => $monthExpenses,
            'year_expenses' => $yearExpenses,
            'month_services' => $monthServices,
            'year_services' => $yearServices,
            'month_net' => bcsub(bcsub($monthIncome, $monthExpenses, 2), $monthServices, 2),
            'year_net' => bcsub(bcsub($yearIncome, $yearExpenses, 2), $yearServices, 2),
            'pending_checks' => $income->pendingChecks($propertyId, $unitId),
            'pending_check_rows' => ($pending = $income->pendingCheckRows($propertyId, $unitId))['rows'],
            'pending_check_count' => $pending['count'],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => $units->values(),
            'property' => $propertyId,
            'unit' => $unitId,
            'years' => $years,
            'months' => collect(range(1, 12))->map(fn (int $month) => [
                'value' => $month,
                'label' => ArabicDate::month($month),
            ])->all(),
            'year' => $year,
            'from' => $fromMonth,
            'to' => $toMonth,
            'period_title' => $fromMonth === $toMonth ? 'صافي الربح الشهري' : 'صافي الربح للفترة',
            'period_label' => $fromMonth === $toMonth ? "{$fromName} {$year}" : "من {$fromName} إلى {$toName} {$year}",
            'year_label' => "سنة {$year}",
            'alerts' => $this->visibleAlerts($alerts->collect($propertyId, $unitId), $user),
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function years(int $current): array
    {
        $dates = [
            Payment::query()->min('paid_on'),
            Payment::query()->max('paid_on'),
            Check::query()->whereNotNull('settled_on')->min('settled_on'),
            Check::query()->whereNotNull('settled_on')->max('settled_on'),
            Expense::query()->min('spent_on'),
            Expense::query()->max('spent_on'),
            ServiceContract::query()->where('payment_settled', true)->whereNotNull('payment_due_on')->min('payment_due_on'),
            ServiceContract::query()->where('payment_settled', true)->whereNotNull('payment_due_on')->max('payment_due_on'),
            ServiceContract::query()->where('payment_settled', true)->whereNull('payment_due_on')->min('start_date'),
            ServiceContract::query()->where('payment_settled', true)->whereNull('payment_due_on')->max('start_date'),
        ];

        $found = [$current];
        foreach ($dates as $date) {
            if ($date) {
                $found[] = (int) substr((string) $date, 0, 4);
            }
        }

        return range(min($found), max($found));
    }

    /**
     * @param  array<int, array{tone: string, title: string, body: string, href: string}>  $alerts
     * @return array<int, array{tone: string, title: string, body: string, href: string}>
     */
    private function visibleAlerts(array $alerts, ?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return array_values(array_filter($alerts, function (array $alert) use ($user) {
            $href = $alert['href'];
            $permission = match (true) {
                str_starts_with($href, '/collections') => 'collections',
                str_contains($href, '/statement') => 'statements',
                str_starts_with($href, '/leases') => 'leases',
                str_starts_with($href, '/service-contracts') => 'services',
                str_starts_with($href, '/expenses') => 'expenses',
                str_starts_with($href, '/properties') => 'properties',
                str_starts_with($href, '/tenants') => 'tenants',
                str_starts_with($href, '/units') => 'units',
                default => 'dashboard',
            };

            return $user->allows($permission);
        }));
    }
}
