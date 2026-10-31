<?php

namespace App\Support;

class LatinDigits
{
    /**
     * Arabic-Indic and Persian digits become 0-9. The Arabic decimal and
     * thousands separators become the signs the rest of the app already expects.
     */
    public static function latin(mixed $value): string
    {
        return strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٫' => '.',
            '٬' => ',',
        ]);
    }

    public static function map(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::latin($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        $mapped = [];
        foreach ($value as $key => $item) {
            $mapped[$key] = self::map($item);
        }

        return $mapped;
    }
}
