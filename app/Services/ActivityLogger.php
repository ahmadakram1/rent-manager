<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Lease;
use Illuminate\Support\Carbon;
use Throwable;

class ActivityLogger
{
    public static function record(string $action, string $subject, string $summary, mixed $at = null): void
    {
        try {
            $log = new ActivityLog([
                'user_id' => auth()->id(),
                'action' => $action,
                'subject' => $subject,
                'summary' => $summary,
            ]);

            if ($at !== null) {
                $log->created_at = Carbon::parse($at);
            }

            $log->save();
        } catch (Throwable) {
            // The business action already succeeded. A log failure must not undo it.
        }
    }

    public static function money(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', ',');
    }

    public static function leaseLine(Lease $lease): string
    {
        $lease->loadMissing('tenant', 'unit');
        $number = filled($lease->contract_number) ? ' '.$lease->contract_number : '';

        return 'العقد'.$number.' للمستأجر '.$lease->tenant->name.' — '.$lease->unit->label;
    }
}
