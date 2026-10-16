<?php

namespace App\Enums;

enum CheckStatus: string
{
    case Pending = 'pending';
    case Deposited = 'deposited';
    case CashedInstead = 'cashed_instead';
    case Returned = 'returned';
    case Partial = 'partial';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار الصرف',
            self::Deposited => 'أُودع في الحساب',
            self::CashedInstead => 'استُبدل بنقد وأُعيد الشيك',
            self::Returned => 'رجع من البنك',
            self::Partial => 'مسدد جزئي',
        };
    }

    public function awaitsCash(): bool
    {
        return in_array($this, [self::Pending, self::Returned, self::Partial], true);
    }
}
