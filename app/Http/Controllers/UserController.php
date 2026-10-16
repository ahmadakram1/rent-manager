<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Property;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        $labels = Access::all();
        $propertyNames = Property::query()->orderBy('name')->pluck('name', 'id');

        $users = User::query()->orderByDesc('is_admin')->orderBy('name')->get()->map(function (User $user) use ($labels, $propertyNames) {
            $names = $user->is_admin
                ? ['كل الأقسام']
                : array_map(fn (string $key) => $labels[$key] ?? $key, $user->permissionKeys());

            return [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'is_admin' => $user->is_admin,
                'role' => $user->is_admin ? 'مدير' : 'مستخدم',
                'permissions' => $names,
                'properties' => $user->is_admin
                    ? []
                    : array_values(array_filter(array_map(
                        fn (int $id) => $propertyNames[$id] ?? null,
                        $user->assignedPropertyIds(),
                    ))),
                'self' => $user->is(auth()->user()),
            ];
        })->values();

        return Inertia::render('Users/Index', ['users' => $users]);
    }

    public function create(): Response
    {
        return Inertia::render('Users/Form', [
            'user' => null,
            'sections' => Access::options(),
            'properties' => $this->propertyOptions(),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = User::query()->create($this->payload($request));
        ActivityLogger::record('created', 'user', 'أُضيف المستخدم '.$user->name);

        return redirect()->route('users.index')->with('success', 'تم إنشاء المستخدم.');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('Users/Form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'is_admin' => $user->is_admin,
                'permissions' => $user->is_admin ? [] : $user->permissionKeys(),
                'property_ids' => $user->assignedPropertyIds(),
                'self' => $user->is(auth()->user()),
            ],
            'sections' => Access::options(),
            'properties' => $this->propertyOptions(),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        if ($user->is(auth()->user()) && ! $request->boolean('is_admin')) {
            return back()->with('error', 'لا يمكن إلغاء صلاحية المدير عن حسابك.');
        }

        if ($user->is_admin && ! $request->boolean('is_admin') && $this->adminCount() <= 1) {
            return back()->with('error', 'يجب أن يبقى مدير واحد على الأقل.');
        }

        $user->update($this->payload($request, $user));
        ActivityLogger::record('updated', 'user', 'عُدّل المستخدم '.$user->name);

        return redirect()->route('users.index')->with('success', 'تم تحديث المستخدم.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->is(auth()->user())) {
            return back()->with('error', 'لا يمكن حذف حسابك.');
        }

        if ($user->is_admin && $this->adminCount() <= 1) {
            return back()->with('error', 'يجب أن يبقى مدير واحد على الأقل.');
        }

        $name = $user->name;
        $user->delete();
        ActivityLogger::record('deleted', 'user', 'حُذف المستخدم '.$name);

        return redirect()->route('users.index')->with('success', 'تم حذف المستخدم.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(UserRequest $request, ?User $user = null): array
    {
        $admin = $request->boolean('is_admin');
        $data = [
            'name' => $request->string('name')->toString(),
            'username' => $request->string('username')->toString(),
            'is_admin' => $admin,
            'permissions' => $admin ? null : array_values($request->input('permissions', [])),
            'property_ids' => array_values(array_map(intval(...), $request->input('property_ids', []))),
        ];

        if ($request->filled('password') || $user === null) {
            $data['password'] = $request->string('password')->toString();
        }

        return $data;
    }

    private function adminCount(): int
    {
        return User::query()->where('is_admin', true)->count();
    }

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    private function propertyOptions()
    {
        return Property::query()->orderBy('name')->get(['id', 'name'])->map(fn (Property $property) => [
            'id' => $property->id,
            'name' => $property->name,
        ])->values();
    }
}
