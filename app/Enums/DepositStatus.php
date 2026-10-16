<?php

namespace App\Enums;

enum DepositStatus: string
{
    case Held = 'held';
    case Returned = 'returned';
    case Withheld = 'withheld';

    public function label(): string
    {
        return match ($this) {
            self::Held => 'محجوز',
            self::Returned => 'أُرجع كاملًا',
            self::Withheld => 'أُرجع جزء وبقي محجوز',
        };
    }
}
