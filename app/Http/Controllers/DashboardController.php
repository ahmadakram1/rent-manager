<?php

namespace App\Http\Controllers;

use App\Models\User;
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

        return Inertia::render('Dashboard', [
            'pending_checks' => $income->pendingChecks(),
            'pending_check_rows' => $pending['rows'],
            'pending_check_count' => $pending['count'],
            'alerts' => $this->visibleAlerts($alerts->collect(), $user),
        ]);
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
