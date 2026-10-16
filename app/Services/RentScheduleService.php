<?php

namespace App\Services;

use App\Enums\ChargeStatus;
use App\Models\Lease;
use App\Models\RentCharge;

class RentScheduleService
{
    public function generate(Lease $lease): void
    {
        $lease->charges()->delete();

        $count = max(1, min(12, (int) ($lease->payment_count ?: 12)));
        $annual = bcadd((string) ($lease->annual_rent ?: bcmul((string) $lease->monthly_rent, (string) $count, 2)), '0', 2);
        $base = bcdiv($annual, (string) $count, 2);
        $assigned = '0.00';
        $used = [];
        $start = $lease->start_date->copy()->startOfMonth();

        for ($i = 0; $i < $count; $i++) {
            $cursor = $start->copy()->addMonths((int) floor($i * 12 / $count));
            $key = $cursor->format('Y-n');
            while (isset($used[$key])) {
                $cursor->addMonth();
                $key = $cursor->format('Y-n');
            }
            $used[$key] = true;

            $day = min((int) $lease->due_day, $cursor->daysInMonth);
            $due = $cursor->copy()->day($day);
            if ($due->lt($lease->start_date)) {
                $due = $lease->start_date->copy();
            }

            $amount = $i === $count - 1 ? bcsub($annual, $assigned, 2) : $base;
            $assigned = bcadd($assigned, $amount, 2);

            RentCharge::query()->create([
                'lease_id' => $lease->id,
                'year' => (int) $cursor->year,
                'month' => (int) $cursor->month,
                'due_date' => $due->toDateString(),
                'amount' => $amount,
                'paid_amount' => 0,
                'status' => ChargeStatus::Due,
                'deferred' => false,
                'deferred_amount' => 0,
            ]);
        }
    }
}
