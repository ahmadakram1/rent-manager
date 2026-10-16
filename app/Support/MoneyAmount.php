<?php

namespace App\Support;

class MoneyAmount
{
    public static function normalize(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = trim((string) $value);
        if ($text === '') {
            return '';
        }

        $text = strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٬' => ',',
            '٫' => '.',
        ]);
        $text = str_replace([' ', "\u{00A0}"], '', $text);

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
            return str_replace(',', '', $text);
        }

        if (preg_match('/^\d+,\d+$/', $text)) {
            return str_replace(',', '.', $text);
        }

        return str_replace(',', '', $text);
    }
}
