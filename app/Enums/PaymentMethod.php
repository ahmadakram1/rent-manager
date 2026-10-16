<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Check = 'check';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'نقد',
            self::Check => 'شيك',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $method) => [
            'value' => $method->value,
            'label' => $method->label(),
        ], self::cases());
    }
}
