<?php

namespace App\Models;

use App\Enums\LeaseStatus;
use App\Enums\UnitKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['property_id', 'label', 'kind', 'floor', 'premise_number', 'rooms', 'area_sqm', 'notes'])]
class Unit extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => UnitKind::class,
            'rooms' => 'integer',
            'area_sqm' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function kindNumber(): string
    {
        $label = trim((string) $this->label);
        if ($label === '') {
            return $this->kind->label();
        }

        if (preg_match('/محل|شقة|بيت/u', $label)) {
            return $label;
        }

        return match ($this->kind) {
            UnitKind::Shop => 'محل رقم '.$label,
            UnitKind::Apartment => 'شقة رقم '.$label,
            UnitKind::House => $label,
        };
    }

    public function placeLine(): string
    {
        $this->loadMissing('property');
        $property = trim((string) $this->property?->name);
        $unit = $this->kindNumber();

        if ($property === '' || $unit === $property) {
            return $unit !== '' ? $unit : $property;
        }

        return $property.' — '.$unit;
    }

    public function activeLease(): ?Lease
    {
        return $this->leases()->where('status', LeaseStatus::Active)->latest('start_date')->first();
    }
}
