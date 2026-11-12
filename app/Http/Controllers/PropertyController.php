<?php

namespace App\Http\Controllers;

use App\Enums\Emirate;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Http\Requests\PropertyRequest;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PropertyController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim($request->string('q')->toString());

        $properties = PropertyScope::properties(Property::query())
            ->with('propertyType')
            ->withCount([
                'units',
                'units as occupied_units_count' => fn ($query) => $query->whereHas(
                    'leases',
                    fn ($leases) => $leases->where('status', 'active')
                ),
            ])
            ->when($term !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Properties/Index', [
            'filters' => ['q' => $term],
            'properties' => [
                'data' => $properties->getCollection()->map(fn (Property $property) => [
                    'id' => $property->id,
                    'name' => $property->name,
                    'kind_label' => $property->kindLabel(),
                    'address' => $this->place($property),
                    'units_count' => $property->units_count,
                    'occupied_count' => $property->occupied_units_count,
                ])->values(),
                'prev' => $properties->previousPageUrl(),
                'next' => $properties->nextPageUrl(),
                'current' => $properties->currentPage(),
                'last' => $properties->lastPage(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Properties/Form', [
            'property' => null,
            'kinds' => PropertyType::options(),
            'emirates' => Emirate::options(),
        ]);
    }

    public function store(PropertyRequest $request): RedirectResponse
    {
        $property = DB::transaction(function () use ($request) {
            $property = Property::query()->create($request->validated());

            $property->load('propertyType');
            if ($property->singleUnit()) {
                $house = $property->behavior() === PropertyKind::House;
                Unit::query()->create([
                    'property_id' => $property->id,
                    'label' => $property->name,
                    'kind' => $house ? UnitKind::House : UnitKind::Shop,
                    'notes' => $house ? 'وحدة البيت الشعبي' : 'وحدة المحل المستقل',
                ]);
            }

            return $property;
        });

        ActivityLogger::record('created', 'property', 'أُضيف العقار '.$property->name);
        if ($property->singleUnit()) {
            $unit = $property->units()->first();
            if ($unit) {
                ActivityLogger::record('created', 'unit', 'أُضيفت الوحدة '.$unit->label.' في '.$property->name);
            }
        }

        return redirect()->route('properties.show', $property)->with('success', 'تم حفظ العقار.');
    }

    public function show(Property $property): Response
    {
        PropertyScope::authorizeProperty($property->id);
        $showExpenses = request()->user()?->allows('expenses') === true;
        $showServices = request()->user()?->allows('services') === true;

        $property->load([
            'units.leases' => fn ($query) => $query->where('status', 'active')->with('tenant'),
        ]);
        if ($showExpenses) {
            $property->load(['expenses' => fn ($query) => $query->latest('spent_on')->limit(5)]);
        }
        if ($showServices) {
            $property->load(['serviceContracts' => fn ($query) => $query->orderBy('end_date')]);
        }

        return Inertia::render('Properties/Show', [
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                'kind' => $property->kind,
                'kind_label' => $property->kindLabel(),
                'address' => $this->place($property),
                'street' => $property->address,
                'municipality' => $property->municipality,
                'sector' => $property->sector,
                'plot_number' => $property->plot_number,
                'property_number' => $property->property_number,
                'plot_address' => $property->plot_address,
                'deed_number' => $property->deed_number,
                'deed_date' => $property->deed_date?->toDateString(),
                'notes' => $property->notes,
                'standalone' => $property->singleUnit(),
            ],
            'units' => $property->units->map(function (Unit $unit) {
                $lease = $unit->leases->first();

                return [
                    'id' => $unit->id,
                    'label' => $unit->label,
                    'kind_label' => $unit->kind->label(),
                    'floor' => $unit->floor,
                    'premise_number' => $unit->premise_number,
                    'rooms' => $unit->rooms,
                    'area_sqm' => $unit->area_sqm === null ? null : (string) $unit->area_sqm,
                    'occupied' => $lease !== null,
                    'tenant' => $lease?->tenant?->name,
                ];
            })->values(),
            'show_expenses' => $showExpenses,
            'show_services' => $showServices,
            'expenses' => $showExpenses ? $property->expenses->map(fn ($expense) => [
                'id' => $expense->id,
                'title' => $expense->title,
                'category_label' => $expense->categoryLabel(),
                'amount' => (string) $expense->amount,
                'spent_on' => $expense->spent_on->toDateString(),
            ])->values() : [],
            'contracts' => $showServices ? $property->serviceContracts->map(fn ($contract) => [
                'id' => $contract->id,
                'title' => $contract->title,
                'provider_name' => $contract->provider_name,
                'end_date' => $contract->end_date->toDateString(),
            ])->values() : [],
        ]);
    }

    public function edit(Property $property): Response
    {
        PropertyScope::authorizeProperty($property->id);

        return Inertia::render('Properties/Form', [
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                'emirate' => $property->emirate?->value,
                'city' => $property->city,
                'area' => $property->area,
                'municipality' => $property->municipality,
                'sector' => $property->sector,
                'plot_number' => $property->plot_number,
                'property_number' => $property->property_number,
                'plot_address' => $property->plot_address,
                'deed_number' => $property->deed_number,
                'deed_date' => $property->deed_date?->toDateString(),
                'address' => $property->address,
                'notes' => $property->notes,
                'kind_label' => $property->kindLabel(),
            ],
            'kinds' => [],
            'emirates' => Emirate::options(),
        ]);
    }

    public function update(PropertyRequest $request, Property $property): RedirectResponse
    {
        PropertyScope::authorizeProperty($property->id);

        DB::transaction(function () use ($request, $property) {
            $property->update($request->validated());

            if ($property->singleUnit()) {
                $property->units()->first()?->update(['label' => $property->name]);
            }
        });

        ActivityLogger::record('updated', 'property', 'عُدّل العقار '.$property->name);

        return redirect()->route('properties.show', $property)->with('success', 'تم تحديث العقار.');
    }

    public function destroy(Property $property): RedirectResponse
    {
        abort_unless(request()->user()?->allows('properties') && request()->user()?->canDelete(), 403);
        PropertyScope::authorizeProperty($property->id);

        $hasLeases = $property->units()->whereHas('leases')->exists();

        if ($hasLeases) {
            return back()->with('error', 'لا يمكن حذف عقار مرتبط بعقود.');
        }

        $name = $property->name;
        $property->delete();
        ActivityLogger::record('deleted', 'property', 'حُذف العقار '.$name);

        return redirect()->route('properties.index')->with('success', 'تم حذف العقار.');
    }

    private function place(Property $property): string
    {
        $street = trim((string) $property->address);
        $covered = function (?string $value) use ($street): bool {
            $value = trim((string) $value);
            if ($value === '' || $street === '') {
                return false;
            }

            if (mb_stripos($street, $value) !== false) {
                return true;
            }

            $pieces = array_values(array_filter(
                preg_split('/\s*[،,]\s*/u', $value) ?: [],
                fn ($piece) => mb_strlen(trim($piece)) >= 2
            ));

            foreach ($pieces as $piece) {
                if (mb_stripos($street, trim($piece)) === false) {
                    return false;
                }
            }

            return $pieces !== [];
        };

        $parts = array_filter([
            $property->emirate?->label(),
            $covered($property->city) ? null : $property->city,
            $covered($property->area) ? null : $property->area,
            $property->plot_number ? 'قسيمة '.$property->plot_number : null,
            $property->plot_address,
            $street !== '' ? $street : null,
        ], fn ($part) => filled($part));

        return implode(' — ', $parts);
    }
}
