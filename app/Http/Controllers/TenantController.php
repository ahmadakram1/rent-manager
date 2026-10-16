<?php

namespace App\Http\Controllers;

use App\Enums\LeaseStatus;
use App\Enums\TenantKind;
use App\Exceptions\EmiratesIdException;
use App\Http\Requests\TenantRequest;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\EmiratesId;
use App\Support\Nationalities;
use App\Support\PropertyScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TenantController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim($request->string('q')->toString());
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);

        $tenants = PropertyScope::tenants(Tenant::query())
            ->withCount(['leases' => fn ($query) => PropertyScope::leases($query)])
            ->when($propertyId, function ($query) use ($propertyId) {
                $query->whereHas('leases.unit', fn ($unit) => $unit->where('property_id', $propertyId));
            })
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $digits = EmiratesId::digits($term);
                $query->where(function ($inner) use ($like, $digits) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('national_id', 'like', $like)
                        ->orWhere('trade_name', 'like', $like)
                        ->orWhere('license_number', 'like', $like);
                    if (strlen($digits) >= 3) {
                        $inner->orWhereRaw(
                            "REPLACE(REPLACE(COALESCE(national_id, ''), '-', ''), ' ', '') like ?",
                            ['%'.$digits.'%']
                        );
                    }
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Tenants/Index', [
            'filters' => [
                'q' => $term,
                'property' => $propertyId ? (string) $propertyId : '',
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'tenants' => [
                'data' => $tenants->getCollection()->map(fn (Tenant $tenant) => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'kind' => $tenant->kind->value,
                    'kind_label' => $tenant->kind->label(),
                    'phone' => $tenant->phone,
                    'email' => $tenant->email,
                    'trade_name' => $tenant->trade_name,
                    'license_number' => $tenant->license_number,
                    'national_id' => EmiratesId::present($tenant->national_id),
                    'nationality' => $tenant->nationality,
                    'unified_number' => $tenant->unified_number,
                    'leases_count' => $tenant->leases_count,
                ])->values(),
                'prev' => $tenants->previousPageUrl(),
                'next' => $tenants->nextPageUrl(),
                'current' => $tenants->currentPage(),
                'last' => $tenants->lastPage(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Tenants/Form', [
            'tenant' => null,
            'kinds' => TenantKind::options(),
            'nationalities' => Nationalities::options(),
            'units' => $this->unitChoices(),
        ]);
    }

    public function readEmiratesId(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
        ], [
            'file.required' => 'اختر ملف الهوية الإماراتية.',
            'file.mimes' => 'صيغة ملف الهوية يجب أن تكون PDF أو صورة.',
            'file.max' => 'حجم ملف الهوية أكبر من المسموح.',
        ]);

        try {
            $card = EmiratesId::read((string) file_get_contents($request->file('file')->getRealPath()));
        } catch (EmiratesIdException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (Throwable) {
            return response()->json(['message' => 'تعذّر قراءة ملف الهوية. تأكد أن الملف هو الهوية الإماراتية.'], 422);
        }

        return response()->json($card);
    }

    public function store(TenantRequest $request): RedirectResponse
    {
        $tenant = Tenant::query()->create($request->safe()->except(['documents']));
        $this->storeDocuments($request, $tenant);
        ActivityLogger::record('created', 'tenant', 'أُضيف المستأجر '.$tenant->name);

        return redirect()->route('tenants.show', $tenant)->with('success', 'تم حفظ المستأجر.');
    }

    public function show(Tenant $tenant): Response
    {
        PropertyScope::authorizeTenant($tenant);
        $tenant->load(['leases.unit.property', 'documents']);

        return Inertia::render('Tenants/Show', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'kind' => $tenant->kind->value,
                'kind_label' => $tenant->kind->label(),
                'phone' => $tenant->phone,
                'email' => $tenant->email,
                'trade_name' => $tenant->trade_name,
                'license_number' => $tenant->license_number,
                'national_id' => EmiratesId::present($tenant->national_id),
                'nationality' => $tenant->nationality,
                'unified_number' => $tenant->unified_number,
                'notes' => $tenant->notes,
                'documents' => $tenant->documents->map(fn (TenantDocument $document) => [
                    'id' => $document->id,
                    'title' => $document->title,
                    'name' => $document->original_name,
                ])->values(),
            ],
            'leases' => $tenant->leases->filter(fn ($lease) => PropertyScope::allowsProperty($lease->unit?->property_id))->map(fn ($lease) => [
                'id' => $lease->id,
                'property' => $lease->unit->property->name,
                'unit' => $lease->unit->label,
                'place' => $lease->unit->placeLine(),
                'status_label' => $lease->status->label(),
                'start_date' => $lease->start_date->toDateString(),
                'end_date' => $lease->end_date->toDateString(),
                'monthly_rent' => (string) $lease->monthly_rent,
            ])->values(),
        ]);
    }

    public function edit(Tenant $tenant): Response
    {
        PropertyScope::authorizeTenant($tenant);
        $tenant->load('documents');

        return Inertia::render('Tenants/Form', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'kind' => $tenant->kind->value,
                'kind_label' => $tenant->kind->label(),
                'phone' => $tenant->phone,
                'email' => $tenant->email,
                'trade_name' => $tenant->trade_name,
                'license_number' => $tenant->license_number,
                'national_id' => EmiratesId::present($tenant->national_id),
                'nationality' => $tenant->nationality,
                'unified_number' => $tenant->unified_number,
                'notes' => $tenant->notes,
                'unit_id' => $tenant->leases()->where('status', LeaseStatus::Active)->latest('start_date')->value('unit_id'),
                'documents' => $tenant->documents->map(fn (TenantDocument $document) => [
                    'id' => $document->id,
                    'title' => $document->title,
                    'name' => $document->original_name,
                ])->values(),
            ],
            'kinds' => TenantKind::options(),
            'nationalities' => Nationalities::options(),
            'units' => $this->unitChoices($tenant),
        ]);
    }

    public function update(TenantRequest $request, Tenant $tenant): RedirectResponse
    {
        PropertyScope::authorizeTenant($tenant);
        $tenant->update($request->safe()->except(['documents']));
        $this->storeDocuments($request, $tenant);
        ActivityLogger::record('updated', 'tenant', 'عُدّل المستأجر '.$tenant->name);

        return redirect()->route('tenants.show', $tenant)->with('success', 'تم تحديث المستأجر.');
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        PropertyScope::authorizeTenant($tenant);
        if ($tenant->leases()->where('status', LeaseStatus::Active)->exists()) {
            return back()->with('error', 'لا يمكن حذف مستأجر لديه عقد ساري.');
        }

        if ($tenant->leases()->exists()) {
            return back()->with('error', 'لا يمكن حذف مستأجر لديه عقود منتهية. تبقى العقود مرتبطة بالمستأجر.');
        }

        $name = $tenant->name;
        $tenant->delete();
        ActivityLogger::record('deleted', 'tenant', 'حُذف المستأجر '.$name);

        return redirect()->route('tenants.index')->with('success', 'تم حذف المستأجر.');
    }

    public function destroyDocument(Tenant $tenant, TenantDocument $document): RedirectResponse
    {
        PropertyScope::authorizeTenant($tenant);
        if ($document->tenant_id !== $tenant->id) {
            abort(404);
        }

        $title = $document->title;
        $name = $tenant->name;
        $document->delete();
        ActivityLogger::record('deleted', 'document', 'حُذف مرفق «'.$title.'» للمستأجر '.$name);

        return back()->with('success', 'تم حذف المرفق.');
    }

    /**
     * @return array<int, array{id: int, label: string, annual_rent: ?string}>
     */
    private function unitChoices(?Tenant $tenant = null): array
    {
        $currentUnitIds = $tenant
            ? $tenant->leases()
                ->where('status', LeaseStatus::Active)
                ->pluck('unit_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        return PropertyScope::units(Unit::query())
            ->with([
                'property:id,name',
                'leases' => fn ($query) => $query->where('status', LeaseStatus::Active)->latest('start_date'),
            ])
            ->get()
            ->filter(function (Unit $unit) use ($currentUnitIds) {
                $occupied = $unit->leases->isNotEmpty();

                return ! $occupied || in_array((int) $unit->id, $currentUnitIds, true);
            })
            ->sortBy(fn (Unit $unit) => $unit->property->name.' '.$unit->label)
            ->map(function (Unit $unit) {
                $lease = $unit->leases->first();

                return [
                    'id' => $unit->id,
                    'label' => $unit->placeLine(),
                    'annual_rent' => $lease ? (string) $lease->annual_rent : null,
                ];
            })
            ->values()
            ->all();
    }

    private function storeDocuments(TenantRequest $request, Tenant $tenant): void
    {
        foreach ($request->file('documents', []) as $index => $row) {
            $file = is_array($row) ? ($row['file'] ?? null) : null;
            if (! $file) {
                continue;
            }
            $title = (string) $request->input('documents.'.$index.'.title', 'مرفق');
            $tenant->documents()->create([
                'title' => $title !== '' ? $title : 'مرفق',
                'path' => $file->store('tenant-documents', 'local'),
                'original_name' => $file->getClientOriginalName(),
            ]);
        }
    }
}
