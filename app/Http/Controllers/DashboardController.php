<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AlertService;
use App\Services\IncomeService;
use App\Support\PropertyScope;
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
        $pending = $income->pendingCheckRows();
        $alertRows = $alerts->collect();
        if ($user?->is_admin) {
            $waiting = $this->waitingApprovals($scope);
            if ($waiting['count'] > 0) {
                array_unshift($alertRows, [
                    'tone' => 'warn',
                    'title' => 'بانتظار الاعتماد',
                    'body' => $waiting['count'] === 1
                        ? 'تحصيل كاش واحد بمبلغ '.$waiting['amount'].' درهم لم يدخل الحساب بعد.'
                        : $waiting['count'].' تحصيلات كاش بمبلغ '.$waiting['amount'].' درهم لم تدخل الحساب بعد.',
                    'href' => '/approvals?status=waiting',
                ]);
            }
        }

        return Inertia::render('Dashboard', [
            'pending_checks' => $income->pendingChecks(),
            'pending_check_rows' => $pending['rows'],
            'pending_check_count' => $pending['count'],
            'alerts' => $this->visibleAlerts($alertRows, $user),
            'reversed_collections' => $user?->is_admin ? $this->reversedCollections($scope) : ['count' => 0, 'href' => '/approvals'],
        ]);
    }

    /**
     * @param  array<int, int>|null  $scope
     * @return array{count: int, amount: string}
     */
    private function waitingApprovals(?array $scope): array
    {
        $query = Payment::query()
            ->where('method', PaymentMethod::Cash)
            ->whereNull('approved_at')
            ->when(is_array($scope), fn ($payments) => $payments->whereHas(
                'unit',
                fn ($unit) => $unit->whereIn('property_id', $scope),
            ));

        return [
            'count' => $query->count(),
            'amount' => ActivityLogger::money(bcadd((string) (clone $query)->sum('amount'), '0', 2)),
        ];
    }

    /**
     * @param  array<int, int>|null  $scope
     * @return array{count: int, href: string}
     */
    private function reversedCollections(?array $scope): array
    {
        $ids = Payment::query()
            ->where('method', PaymentMethod::Cash)
            ->whereNull('approved_at')
            ->whereNotNull('withdrawn_at')
            ->when(is_array($scope), fn ($query) => $query->whereHas(
                'unit',
                fn ($unit) => $unit->whereIn('property_id', $scope),
            ))
            ->orderByDesc('withdrawn_at')
            ->orderByDesc('id')
            ->pluck('id');

        $count = $ids->count();
        $href = '/approvals?status=waiting';
        if ($count === 1) {
            $href .= '&focus='.$ids->first();
        } elseif ($count > 1) {
            $href .= '&withdrawn=1';
        }

        return ['count' => $count, 'href' => $href];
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

        return array_values(array_filter(array_map(function (array $alert) use ($user) {
            $href = $alert['href'];

            if (str_contains($href, '/collections/create') && ! $user->canEdit()) {
                $alert['href'] = '/collections';
                $href = $alert['href'];
            }

            if (str_contains($href, '/statement') && ! $user->allows('statements') && $user->allows('collections')) {
                $alert['href'] = '/collections';
                $href = $alert['href'];
            }

            $permission = match (true) {
                str_starts_with($href, '/approvals') => 'dashboard',
                str_starts_with($href, '/collections') => 'collections',
                str_contains($href, '/statement') => 'statements',
                str_starts_with($href, '/leases') => 'leases',
                str_starts_with($href, '/service-contracts') => 'services',
                str_starts_with($href, '/expenses') => 'expenses',
                str_starts_with($href, '/properties') => 'property-area',
                str_starts_with($href, '/tenants') => 'tenants',
                str_starts_with($href, '/units') => 'unit-area',
                default => 'dashboard',
            };

            return $user->allows($permission) ? $alert : null;
        }, $alerts)));
    }
}
