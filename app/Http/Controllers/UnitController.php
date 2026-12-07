<?php

namespace App\Http\Controllers;

use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Http\Requests\UnitRequest;
use App\Models\Property;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim($request->string('q')->toString());
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);
        $direction = $request->string('dir')->toString() === 'desc' ? 'desc' : 'asc';

        $units = PropertyScope::units(Unit::query())
            ->with(['property', 'leases' => fn ($query) => $query->where('status', 'active')->with('tenant')])
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('label', 'like', $like)
                        ->orWhereHas('property', fn ($property) => $property->where('name', 'like', $like));
                });
            })
            ->orderBy('property_id', $direction)
            ->orderBy('label', $direction)
            ->orderBy('id', $direction)
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Units/Index', [
            'filters' => ['q' => $term, 'property' => $propertyId ?: null, 'dir' => $direction],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => [
                'data' => $units->getCollection()->map(function (Unit $unit) {
                    $lease = $unit->leases->first();

                    return [
                        'id' => $unit->id,
                        'label' => $unit->label,
                        'kind_label' => $unit->kind->label(),
                        'floor' => $unit->floor,
                        'property' => $unit->property->name,
                        'occupied' => $lease !== null,
                        'status_label' => $lease !== null ? 'مشغولة' : 'شاغرة',
                        'tenant' => $lease?->tenant?->name,
                    ];
                })->values(),
                'from' => $units->firstItem() ?? 1,
                'total' => $units->total(),
                'prev' => $units->previousPageUrl(),
                'next' => $units->nextPageUrl(),
                'current' => $units->currentPage(),
                'last' => $units->lastPage(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Units/Form', [
            'unit' => null,
            'kinds' => UnitKind::options(),
            'properties' => $this->propertyOptions(),
            'selected_property' => PropertyScope::requested($request->integer('property') ?: null),
        ]);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        PropertyScope::authorizeProperty($request->integer('property_id'));
        $property = Property::query()->findOrFail($request->integer('property_id'));
        $this->guardUnit($property, UnitKind::from($request->string('kind')->toString()), null);

        $unit = Unit::query()->create($request->validated());
        $unit->load('property');
        ActivityLogger::record('created', 'unit', 'أُضيفت الوحدة '.$unit->label.' في '.$unit->property->name);

        return redirect()->route('properties.show', $unit->property_id)->with('success', 'تم حفظ الوحدة.');
    }

    public function show(Unit $unit): RedirectResponse
    {
        PropertyScope::authorizeUnit($unit);

        return redirect()->route('units.statement', $unit);
    }

    public function edit(Unit $unit): Response
    {
        PropertyScope::authorizeUnit($unit);

        return Inertia::render('Units/Form', [
            'unit' => [
                'id' => $unit->id,
                'property_id' => $unit->property_id,
                'label' => $unit->label,
                'kind' => $unit->kind->value,
                'floor' => $unit->floor,
                'premise_number' => $unit->premise_number,
                'rooms' => $unit->rooms ?? '',
                'area_sqm' => $unit->area_sqm === null ? '' : (string) $unit->area_sqm,
                'notes' => $unit->notes,
                'locked_property' => $unit->property->singleUnit(),
            ],
            'kinds' => UnitKind::options(),
            'properties' => $this->propertyOptions(),
            'selected_property' => $unit->property_id,
        ]);
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse
    {
        PropertyScope::authorizeUnit($unit);
        PropertyScope::authorizeProperty($request->integer('property_id'));
        $property = Property::query()->findOrFail($request->integer('property_id'));
        $this->guardUnit($property, UnitKind::from($request->string('kind')->toString()), $unit);
        $unit->update($request->validated());
        $unit->load('property');
        ActivityLogger::record('updated', 'unit', 'عُدّلت الوحدة '.$unit->label.' في '.$unit->property->name);

        return redirect()->route('properties.show', $unit->property_id)->with('success', 'تم تحديث الوحدة.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        abort_unless(request()->user()?->allows('units') && request()->user()?->canDelete(), 403);
        PropertyScope::authorizeUnit($unit);

        if ($unit->property->singleUnit()) {
            return back()->with('error', 'لا يمكن حذف الوحدة الوحيدة لهذا العقار.');
        }

        if ($unit->leases()->exists()) {
            return back()->with('error', 'لا يمكن حذف وحدة مرتبطة بعقد.');
        }

        $propertyId = $unit->property_id;
        $unit->loadMissing('property');
        $summary = 'حُذفت الوحدة '.$unit->label.' في '.$unit->property->name;
        $unit->delete();
        ActivityLogger::record('deleted', 'unit', $summary);

        return redirect()->route('properties.show', $propertyId)->with('success', 'تم حذف الوحدة.');
    }

    private function guardUnit(Property $property, UnitKind $kind, ?Unit $current): void
    {
        if ($property->singleUnit() && ($current === null || $current->property_id !== $property->id)) {
            throw ValidationException::withMessages([
                'property_id' => 'هذا العقار يضم وحدة واحدة فقط.',
            ]);
        }

        if ($property->behavior() === PropertyKind::Standalone && $current && $kind !== UnitKind::Shop) {
            throw ValidationException::withMessages([
                'kind' => 'وحدة المحل المستقل تبقى محلًا.',
            ]);
        }

        if ($property->behavior() === PropertyKind::House && $kind !== UnitKind::House) {
            throw ValidationException::withMessages([
                'kind' => 'وحدة البيت الشعبي تبقى بيتًا.',
            ]);
        }

        if ($property->behavior() === PropertyKind::Shops && $kind !== UnitKind::Shop) {
            throw ValidationException::withMessages([
                'kind' => 'بناية المحلات لا تضم إلا محلات.',
            ]);
        }

        if ($property->behavior() === PropertyKind::Building && $kind === UnitKind::House) {
            throw ValidationException::withMessages([
                'kind' => 'العمارة تضم شققًا ومحلات.',
            ]);
        }
    }

    private function propertyOptions()
    {
        return PropertyScope::properties(Property::query())->orderBy('name')->get()->map(fn (Property $property) => [
            'id' => $property->id,
            'name' => $property->name,
            'kind_label' => $property->kindLabel(),
            'standalone' => $property->behavior() === PropertyKind::Standalone,
            'shops' => $property->behavior() === PropertyKind::Shops,
            'house' => $property->behavior() === PropertyKind::House,
        ])->values();
    }
}
