<?php

namespace App\Models;

use App\Enums\TenantKind;
use App\Support\EmiratesId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'kind', 'phone', 'email', 'trade_name', 'license_number', 'national_id', 'nationality', 'unified_number', 'notes'])]
class Tenant extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => TenantKind::class,
        ];
    }

    protected function nationalId(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value) => $value === null ? null : (EmiratesId::format($value) ?? $value),
        );
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TenantDocument::class);
    }
}
