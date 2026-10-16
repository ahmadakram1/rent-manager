<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Electricity = 'electricity';
    case Maintenance = 'maintenance';
    case Guard = 'guard';
    case Paint = 'paint';
    case Accountant = 'accountant';
    case Municipality = 'municipality';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Electricity => 'كهرباء البناية',
            self::Maintenance => 'صيانة البناية',
            self::Guard => 'راتب الحارس',
            self::Paint => 'صبغ المبنى',
            self::Accountant => 'أتعاب المحاسب',
            self::Municipality => 'رسوم بلدية',
            self::Other => 'أخرى',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $category) => [
            'value' => $category->value,
            'label' => $category->label(),
        ], self::cases());
    }
}
