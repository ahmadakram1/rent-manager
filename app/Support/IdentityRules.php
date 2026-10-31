<?php

namespace App\Support;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

class IdentityRules
{
    public static function fifteenDigits(string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($message): void {
            if ($value === null || $value === '') {
                return;
            }

            $compact = preg_replace('/[\s\-]+/', '', LatinDigits::latin($value)) ?? '';
            if (! preg_match('/^\d{15}$/', $compact)) {
                $fail($message);
            }
        };
    }

    public static function minDigits(int $min, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($min, $message): void {
            if ($value === null || $value === '') {
                return;
            }

            $digits = preg_replace('/\D+/', '', LatinDigits::latin($value)) ?? '';
            if (strlen($digits) < $min) {
                $fail($message);
            }
        };
    }

    /**
     * An Emirates ID that expires today is still valid. The calendar day is Asia/Dubai.
     */
    public static function isCurrentExpiry(string $expiry, ?DateTimeInterface $now = null): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry) !== 1) {
            return false;
        }

        $today = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable('now'))
            ->setTimezone(new DateTimeZone('Asia/Dubai'))
            ->format('Y-m-d');

        return $expiry >= $today;
    }
}
