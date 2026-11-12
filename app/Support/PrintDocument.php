<?php

namespace App\Support;

use Carbon\Carbon;

class PrintDocument
{
    public static function officeEn(): string
    {
        return (string) config('rent.office.en');
    }

    public static function officeAr(): string
    {
        return (string) config('rent.office.ar');
    }

    /**
     * @return array{en_label: string, ar_label: string, value: string}
     */
    public static function field(string $en, string $ar, mixed $value): array
    {
        $text = trim((string) ($value ?? ''));

        return [
            'en_label' => $en,
            'ar_label' => $ar,
            'value' => $text !== '' ? $text : '—',
        ];
    }

    /**
     * @return array{rule: true}
     */
    public static function rule(): array
    {
        return ['rule' => true];
    }

    public static function date(mixed $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        return Carbon::parse($date, 'Asia/Dubai')->format('d/m/Y');
    }

    public static function money(string $amount): string
    {
        $normalized = bcadd($amount, '0', 2);
        $negative = str_starts_with($normalized, '-');
        $digits = ltrim($normalized, '-');
        $shown = str_ends_with($digits, '.00')
            ? number_format((int) $digits)
            : number_format((float) $digits, 2);
        $text = $shown.' '.(string) config('rent.currency');

        return $negative ? '− '.$text : $text;
    }
}
