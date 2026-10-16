<?php

namespace App\Http\Controllers;

use App\Enums\PropertyKind;
use App\Http\Requests\PropertyTypeRequest;
use App\Models\PropertyType;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PropertyTypeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('PropertyTypes/Index', [
            'types' => PropertyType::query()->withCount('properties')->orderBy('sort')->orderBy('name')->get()->map(fn (PropertyType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'behavior' => $type->behavior->value,
                'behavior_label' => $type->behavior->label(),
                'is_system' => $type->is_system,
                'properties_count' => $type->properties_count,
            ])->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('PropertyTypes/Form', [
            'type' => null,
            'behaviors' => PropertyKind::options(),
        ]);
    }

    public function store(PropertyTypeRequest $request): RedirectResponse
    {
        $max = (int) PropertyType::query()->max('sort');
        $type = PropertyType::query()->create([
            'name' => $request->string('name')->toString(),
            'code' => PropertyType::makeCode(),
            'behavior' => $request->string('behavior')->toString(),
            'sort' => $max + 1,
            'is_system' => false,
        ]);
        ActivityLogger::record('created', 'property_type', 'أُضيف نوع العقار '.$type->name);

        return redirect()->route('property-types.index')->with('success', 'تم حفظ نوع العقار.');
    }

    public function edit(PropertyType $propertyType): Response
    {
        return Inertia::render('PropertyTypes/Form', [
            'type' => [
                'id' => $propertyType->id,
                'name' => $propertyType->name,
                'behavior' => $propertyType->behavior->value,
                'is_system' => $propertyType->is_system,
            ],
            'behaviors' => PropertyKind::options(),
        ]);
    }

    public function update(PropertyTypeRequest $request, PropertyType $propertyType): RedirectResponse
    {
        $propertyType->update([
            'name' => $request->string('name')->toString(),
            'behavior' => $propertyType->is_system ? $propertyType->behavior->value : $request->string('behavior')->toString(),
        ]);
        ActivityLogger::record('updated', 'property_type', 'عُدّل نوع العقار '.$propertyType->name);

        return redirect()->route('property-types.index')->with('success', 'تم تحديث نوع العقار.');
    }

    public function destroy(PropertyType $propertyType): RedirectResponse
    {
        if ($propertyType->properties()->exists()) {
            return back()->with('error', 'لا يمكن حذف نوع مربوط بعقار.');
        }

        $name = $propertyType->name;
        $propertyType->delete();
        ActivityLogger::record('deleted', 'property_type', 'حُذف نوع العقار '.$name);

        return back()->with('success', 'تم حذف نوع العقار.');
    }
}
