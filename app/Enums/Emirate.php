<?php

namespace App\Enums;

enum Emirate: string
{
    case AbuDhabi = 'abu_dhabi';
    case Ajman = 'ajman';
    case Fujairah = 'fujairah';
    case Sharjah = 'sharjah';
    case RasAlKhaimah = 'ras_al_khaimah';
    case UmmAlQuwain = 'umm_al_quwain';
    case Dubai = 'dubai';

    public function label(): string
    {
        return match ($this) {
            self::AbuDhabi => 'أبوظبي',
            self::Ajman => 'عجمان',
            self::Fujairah => 'الفجيرة',
            self::Sharjah => 'الشارقة',
            self::RasAlKhaimah => 'رأس الخيمة',
            self::UmmAlQuwain => 'أم القيوين',
            self::Dubai => 'دبي',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $emirate) => [
            'value' => $emirate->value,
            'label' => $emirate->label(),
        ], self::cases());
    }

    public static function detect(string $text): ?self
    {
        $haystack = strtoupper($text);
        $needles = [
            'RAS AL KHAIMAH' => self::RasAlKhaimah,
            'RAS AL-KHAIMAH' => self::RasAlKhaimah,
            'RAS AL KHAIMA' => self::RasAlKhaimah,
            'UMM AL QUWAIN' => self::UmmAlQuwain,
            'UMM AL-QUWAIN' => self::UmmAlQuwain,
            'UMM AL QAIWAIN' => self::UmmAlQuwain,
            'ABU DHABI' => self::AbuDhabi,
            'FUJAIRAH' => self::Fujairah,
            'FUJEIRAH' => self::Fujairah,
            'SHARJAH' => self::Sharjah,
            'AJMAN' => self::Ajman,
            'DUBAI' => self::Dubai,
            'KHOR FAKKAN' => self::Sharjah,
            'KHORFAKKAN' => self::Sharjah,
            'KHOR FAKAN' => self::Sharjah,
            'KALBA' => self::Sharjah,
            'DIBBA' => self::Sharjah,
            'AL DHAID' => self::Sharjah,
            'AL AIN' => self::AbuDhabi,
        ];

        foreach ($needles as $needle => $emirate) {
            if (str_contains($haystack, 'EMIRATE OF '.$needle)) {
                return $emirate;
            }
        }

        foreach ($needles as $needle => $emirate) {
            if (str_contains($haystack, $needle)) {
                return $emirate;
            }
        }

        return null;
    }

    public static function fromCity(?string $city): ?self
    {
        return match (trim((string) $city)) {
            'أبوظبي', 'العين' => self::AbuDhabi,
            'عجمان' => self::Ajman,
            'الفجيرة' => self::Fujairah,
            'الشارقة', 'خورفكان', 'كلباء', 'دبا الحصن', 'الذيد' => self::Sharjah,
            'رأس الخيمة' => self::RasAlKhaimah,
            'أم القيوين' => self::UmmAlQuwain,
            'دبي' => self::Dubai,
            default => null,
        };
    }
}
