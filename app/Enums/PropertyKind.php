<?php

namespace App\Enums;

enum PropertyKind: string
{
    case Building = 'building';
    case Shops = 'shops';
    case Standalone = 'standalone';
    case House = 'house';

    public function label(): string
    {
        return match ($this) {
            self::Building => 'عمارة',
            self::Shops => 'بناية محلات',
            self::Standalone => 'محل مستقل',
            self::House => 'بيت شعبي',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Building => 'عمارة فيها شقق، ويمكن أن تضم محلات داخلها.',
            self::Shops => 'بناية محلات فقط، بدون شقق.',
            self::Standalone => 'محل خارج العمائر. يُحفظ كعقار مع وحدة واحدة.',
            self::House => 'بيت شعبي. يُحفظ كعقار مع وحدة واحدة.',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, hint: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => [
            'value' => $kind->value,
            'label' => $kind->label(),
            'hint' => $kind->hint(),
        ], self::cases());
    }

    public function singleUnit(): bool
    {
        return $this === self::Standalone || $this === self::House;
    }
}
