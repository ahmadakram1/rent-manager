<?php

namespace App\Enums;

enum UnitKind: string
{
    case Apartment = 'apartment';
    case Shop = 'shop';
    case House = 'house';

    public function label(): string
    {
        return match ($this) {
            self::Apartment => 'شقة',
            self::Shop => 'محل',
            self::House => 'بيت شعبي',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => [
            'value' => $kind->value,
            'label' => $kind->label(),
        ], self::cases());
    }
}
