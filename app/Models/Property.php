<?php

namespace App\Models;

use App\Enums\Emirate;
use App\Enums\PropertyKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'kind', 'emirate', 'city', 'area', 'municipality', 'sector', 'plot_number', 'property_number', 'plot_address', 'deed_number', 'deed_date', 'address', 'notes'])]
class Property extends Model
{
    protected function casts(): array
    {
        return [
            'emirate' => Emirate::class,
            'deed_date' => 'date',
        ];
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class, 'kind', 'code');
    }

    public function behavior(): PropertyKind
    {
        $behavior = $this->propertyType?->behavior;

        return $behavior instanceof PropertyKind
            ? $behavior
            : (PropertyKind::tryFrom((string) $this->kind) ?? PropertyKind::Building);
    }

    public function kindLabel(): string
    {
        return $this->propertyType?->name ?? $this->behavior()->label();
    }

    public function singleUnit(): bool
    {
        return $this->behavior()->singleUnit();
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function serviceContracts(): HasMany
    {
        return $this->hasMany(ServiceContract::class);
    }
}
