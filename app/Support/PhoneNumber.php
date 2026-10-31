<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Digits only, with a country code when the number is a UAE local mobile.
     */
    public static function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', LatinDigits::latin($value)) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (preg_match('/^0[2-9]\d{8}$/', $digits) === 1) {
            $digits = '971'.substr($digits, 1);
        }

        if (preg_match('/^[1-9]\d{7,14}$/', $digits) !== 1) {
            return null;
        }

        return $digits;
    }

    public static function valid(?string $value): bool
    {
        return self::digits($value) !== null;
    }

    public static function e164(?string $value): ?string
    {
        $digits = self::digits($value);

        return $digits === null ? null : '+'.$digits;
    }

    public static function whatsapp(?string $value): ?string
    {
        return self::digits($value);
    }
}
