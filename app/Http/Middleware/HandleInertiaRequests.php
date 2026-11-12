<?php

namespace App\Http\Middleware;

use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'name' => $request->user()->name,
                    'is_admin' => $request->user()->is_admin,
                    'permissions' => $request->user()->permissionKeys(),
                    'property_access' => ! $request->user()->is_admin && $request->user()->assignedPropertyIds() !== [],
                    'can_edit' => $request->user()->canEdit(),
                    'can_delete' => $request->user()->canDelete(),
                    'can_create_property' => $request->user()->allows('properties') && $request->user()->canEdit(),
                    'can_delete_property' => $request->user()->allows('properties') && $request->user()->canDelete(),
                    'can_delete_unit' => $request->user()->allows('units') && $request->user()->canDelete(),
                    'two_factor_enabled' => app(TwoFactorService::class)->enabled($request->user()),
                ] : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'receipt_url' => $request->session()->get('receipt_url'),
            ],
            'currency' => config('rent.currency'),
        ];
    }
}
