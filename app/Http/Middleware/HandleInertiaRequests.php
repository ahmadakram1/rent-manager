<?php

namespace App\Http\Middleware;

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
                    'can_create_property' => $request->user()->allows('properties'),
                    'can_delete_property' => $request->user()->allows('properties'),
                    'can_delete_unit' => $request->user()->allows('units'),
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
