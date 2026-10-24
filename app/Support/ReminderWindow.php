<?php

namespace App\Support;

use DateTimeImmutable;

class ReminderWindow
{
    public static function daysRemaining(string $end, string $today): int
    {
        $diff = (new DateTimeImmutable($today))->diff(new DateTimeImmutable($end));

        return (int) $diff->format('%r%a');
    }

    public static function status(string $end, string $today, bool $completed, bool $missing): string
    {
        if ($completed) {
            return 'completed';
        }

        if ($missing) {
            return 'missing';
        }

        $days = self::daysRemaining($end, $today);

        if ($days < 0) {
            return 'overdue';
        }

        if ($days === 0) {
            return 'due_today';
        }

        return 'upcoming';
    }

    public static function priority(string $status, int $days): string
    {
        if (in_array($status, ['overdue', 'due_today', 'missing'], true) || $days <= 7) {
            return 'high';
        }

        if ($days <= 30) {
            return 'normal';
        }

        return 'low';
    }

    public static function defaultOn(string $start, string $end, int $alertDays): string
    {
        $days = max(0, $alertDays);
        $on = (new DateTimeImmutable($end))->modify('-'.$days.' days')->format('Y-m-d');

        if ($on < $start) {
            return $start;
        }

        if ($on > $end) {
            return $end;
        }

        return $on;
    }

    public static function message(string $name, ?string $contract, string $end, int $days): string
    {
        $number = filled($contract) ? ' رقم '.$contract : '';
        $when = $days < 0
            ? 'انتهى منذ '.abs($days).' يومًا'
            : ($days === 0 ? 'ينتهي اليوم' : 'ينتهي بعد '.$days.' يومًا في '.$end);

        return 'تذكير: عقد '.$name.$number.' '.$when.'.';
    }
}
