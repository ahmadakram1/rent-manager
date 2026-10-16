<?php

namespace App\Enums;

enum DepositCheckStatus: string
{
    case Pending = 'pending';
    case Deposited = 'deposited';
    case CashedInstead = 'cashed_instead';
    case GivenBack = 'given_back';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار الصرف',
            self::Deposited => 'أُودع في الحساب',
            self::CashedInstead => 'استُبدل بنقد وأُعيد الشيك',
            self::GivenBack => 'أُعيد للمستأجر',
        };
    }
}
