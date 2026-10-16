<?php

namespace App\Models;

use App\Enums\PropertyKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'code', 'behavior', 'sort', 'is_system'])]
class PropertyType extends Model
{
    protected function casts(): array
    {
        return [
            'behavior' => PropertyKind::class,
            'is_system' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'kind', 'code');
    }

    public static function makeCode(): string
    {
        do {
            $code = 'type-'.Str::lower(Str::random(8));
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * @return array<int, array{value: string, label: string, hint: string}>
     */
    public static function options(): array
    {
        return self::query()
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->map(fn (self $type) => [
                'value' => $type->code,
                'label' => $type->name,
                'hint' => $type->behavior->hint(),
            ])
            ->all();
    }
}
