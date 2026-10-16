<?php

namespace App\Support;

use App\Enums\ChargeStatus;
use App\Models\RentCharge;

class ChargeLabel
{
    public static function for(RentCharge $charge, bool $pendingCheck): string
    {
        if ($charge->waived && bccomp((string) $charge->paid_amount, '0', 2) === 1) {
            return 'أُسقط الباقي';
        }

        if ($pendingCheck && $charge->status === ChargeStatus::Paid) {
            return 'بانتظار صرف الشيك';
        }

        if ($charge->status === ChargeStatus::Paid) {
            return 'مسدد';
        }

        if ($charge->deferred) {
            $deferred = bcadd((string) ($charge->deferred_amount ?? 0), '0', 2);
            if (bccomp($deferred, '0', 2) === 1 && bccomp($deferred, $charge->remaining(), 2) === -1) {
                return 'مؤجّل جزئيًا';
            }

            return 'مؤجّل ومطلوب';
        }

        if ($charge->due_date->lt(today())) {
            return $charge->status === ChargeStatus::Partial ? 'متأخر جزئيًا' : 'متأخر';
        }

        if ($charge->due_date->isToday()) {
            return 'مستحق اليوم';
        }

        if ($charge->status === ChargeStatus::Partial) {
            return 'مسدد جزئيًا';
        }

        return 'قادم';
    }
}
