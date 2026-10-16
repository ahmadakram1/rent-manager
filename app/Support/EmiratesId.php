<?php

namespace App\Support;

use App\Exceptions\EmiratesIdException;
use DateTimeInterface;

class EmiratesId
{
    public static function digits(mixed $value): string
    {
        $text = strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        return preg_replace('/\D+/', '', $text) ?? '';
    }

    public static function format(mixed $value): ?string
    {
        $digits = self::digits($value);
        if (strlen($digits) !== 15) {
            return null;
        }

        return substr($digits, 0, 3)
            .'-'.substr($digits, 3, 4)
            .'-'.substr($digits, 7, 7)
            .'-'.substr($digits, 14, 1);
    }

    public static function present(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = (string) $value;
        if ($text === '') {
            return '';
        }

        return self::format($text) ?? $text;
    }

    /**
     * Read a PDF or image of an Emirates ID. Expired cards and unreadable files throw.
     *
     * @return array{name: string, national_id: string, nationality: string, expiry: string}
     */
    public static function read(string $binary, ?DateTimeInterface $now = null): array
    {
        return self::accept((new EmiratesIdScan)->extract($binary), $now);
    }

    /**
     * @param  array{name?: string, national_id?: string, nationality?: string, expiry?: string}  $card
     * @return array{name: string, national_id: string, nationality: string, expiry: string}
     */
    public static function accept(array $card, ?DateTimeInterface $now = null): array
    {
        $nationality = (string) ($card['nationality'] ?? '');
        if (! in_array($nationality, Nationalities::values(), true)) {
            throw new EmiratesIdException('جنسية الهوية غير موجودة في قائمة الجنسيات.');
        }

        $nationalId = self::format($card['national_id'] ?? null);
        $name = trim((string) ($card['name'] ?? ''));
        if ($nationalId === null || ! str_starts_with(self::digits($nationalId), '784') || $name === '') {
            throw new EmiratesIdException('تعذّر قراءة ملف الهوية. تأكد أن الملف هو الهوية الإماراتية.');
        }

        $expiry = (string) ($card['expiry'] ?? '');
        if (! IdentityRules::isCurrentExpiry($expiry, $now)) {
            throw new EmiratesIdException('الهوية الإماراتية منتهية الصلاحية. لا يمكن اعتمادها.');
        }

        return [
            'name' => $name,
            'national_id' => $nationalId,
            'nationality' => $nationality,
            'expiry' => $expiry,
        ];
    }

    /**
     * Parse three TD1 machine-readable lines. Returns null when the check digits do not hold.
     *
     * @return array{name: string, national_id: string, nationality: string, expiry: string}|null
     */
    public static function fromMachineLines(string $first, string $second, string $third): ?array
    {
        $first = strtoupper(trim($first));
        $second = strtoupper(trim($second));
        $third = strtoupper(trim($third));
        if (! self::checks($first, $second, $third)) {
            return null;
        }

        $number = substr($first, 15, 15);
        $formatted = self::format($number);
        if ($formatted === null || ! str_starts_with($number, '784')) {
            return null;
        }

        $expiry = self::mrzExpiry(substr($second, 8, 6));
        $name = self::mrzName($third);
        if ($expiry === null || $name === '') {
            return null;
        }

        $nationality = self::nationalityFromCode(substr($second, 15, 3));
        if ($nationality === '') {
            throw new EmiratesIdException('جنسية الهوية غير موجودة في قائمة الجنسيات.');
        }

        return [
            'name' => $name,
            'national_id' => $formatted,
            'nationality' => $nationality,
            'expiry' => $expiry,
        ];
    }

    public static function nationalityFromCode(string $code): string
    {
        $name = self::codes()[$code] ?? '';
        if ($name !== '' && in_array($name, Nationalities::values(), true)) {
            return $name;
        }

        return Nationalities::match($code);
    }

    private static function checks(string $first, string $second, string $third): bool
    {
        if (strlen($first) !== 30 || strlen($second) !== 30 || strlen($third) !== 30) {
            return false;
        }

        foreach ([$first, $second, $third] as $line) {
            if (preg_match('/^[A-Z0-9<]{30}$/', $line) !== 1) {
                return false;
            }
        }

        if (! str_starts_with($first, 'I')) {
            return false;
        }

        $composite = substr($first, 5, 25).substr($second, 0, 7).substr($second, 8, 7).substr($second, 18, 11);

        return $first[14] === self::checkDigit(substr($first, 5, 9))
            && $second[6] === self::checkDigit(substr($second, 0, 6))
            && $second[14] === self::checkDigit(substr($second, 8, 6))
            && $second[29] === self::checkDigit($composite);
    }

    private static function checkDigit(string $value): string
    {
        $weights = [7, 3, 1];
        $sum = 0;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $sum += self::mrzValue($value[$i]) * $weights[$i % 3];
        }

        return (string) ($sum % 10);
    }

    private static function mrzValue(string $char): int
    {
        if ($char === '<') {
            return 0;
        }

        if ($char >= '0' && $char <= '9') {
            return ord($char) - 48;
        }

        if ($char >= 'A' && $char <= 'Z') {
            return ord($char) - 55;
        }

        return 0;
    }

    private static function mrzExpiry(string $yymmdd): ?string
    {
        if (preg_match('/^\d{6}$/', $yymmdd) !== 1) {
            return null;
        }

        $year = (int) substr($yymmdd, 0, 2);
        $year += $year >= 70 ? 1900 : 2000;
        $month = (int) substr($yymmdd, 2, 2);
        $day = (int) substr($yymmdd, 4, 2);
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private static function mrzName(string $line): string
    {
        $line = rtrim($line, '<');
        [$surname, $given] = array_pad(explode('<<', $line, 2), 2, '');
        $name = trim(str_replace('<', ' ', $given).' '.str_replace('<', ' ', $surname));
        $name = preg_replace('/\s+/', ' ', $name) ?? $name;
        if ($name === '' || preg_match('/[A-Z]/', $name) !== 1) {
            return '';
        }

        return mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * ICAO nationality codes that already exist in the tenant nationality list.
     *
     * @return array<string, string>
     */
    private static function codes(): array
    {
        return [
            'ARE' => 'الإمارات', 'SAU' => 'السعودية', 'KWT' => 'الكويت', 'BHR' => 'البحرين',
            'QAT' => 'قطر', 'OMN' => 'عمان', 'YEM' => 'اليمن', 'JOR' => 'الأردن',
            'SYR' => 'سوريا', 'LBN' => 'لبنان', 'PSE' => 'فلسطين', 'IRQ' => 'العراق',
            'EGY' => 'مصر', 'SDN' => 'السودان', 'SSD' => 'جنوب السودان', 'LBY' => 'ليبيا',
            'TUN' => 'تونس', 'DZA' => 'الجزائر', 'MAR' => 'المغرب', 'MRT' => 'موريتانيا',
            'IND' => 'الهند', 'PAK' => 'باكستان', 'BGD' => 'بنغلاديش', 'NPL' => 'نيبال',
            'LKA' => 'سريلانكا', 'MDV' => 'المالديف', 'AFG' => 'أفغانستان', 'PHL' => 'الفلبين',
            'IDN' => 'إندونيسيا', 'MYS' => 'ماليزيا', 'SGP' => 'سنغافورة', 'THA' => 'تايلاند',
            'VNM' => 'فيتنام', 'MMR' => 'ميانمار', 'KHM' => 'كمبوديا', 'LAO' => 'لاوس',
            'BRN' => 'بروناي', 'CHN' => 'الصين', 'HKG' => 'هونغ كونغ', 'TWN' => 'تايوان',
            'JPN' => 'اليابان', 'KOR' => 'كوريا الجنوبية', 'PRK' => 'كوريا الشمالية', 'MNG' => 'منغوليا',
            'IRN' => 'إيران', 'TUR' => 'تركيا', 'AZE' => 'أذربيجان', 'ARM' => 'أرمينيا',
            'GEO' => 'جورجيا', 'KAZ' => 'كازاخستان', 'UZB' => 'أوزبكستان', 'TJK' => 'طاجيكستان',
            'TKM' => 'تركمانستان', 'KGZ' => 'قيرغيزستان', 'ETH' => 'إثيوبيا', 'ERI' => 'إريتريا',
            'KEN' => 'كينيا', 'UGA' => 'أوغندا', 'TZA' => 'تنزانيا', 'RWA' => 'رواندا',
            'BDI' => 'بوروندي', 'NGA' => 'نيجيريا', 'GHA' => 'غانا', 'SOM' => 'الصومال',
            'DJI' => 'جيبوتي', 'COM' => 'جزر القمر', 'ZAF' => 'جنوب أفريقيا', 'ZWE' => 'زيمبابوي',
            'ZMB' => 'زامبيا', 'MOZ' => 'موزمبيق', 'MDG' => 'مدغشقر', 'MUS' => 'موريشيوس',
            'SYC' => 'سيشل', 'AGO' => 'أنغولا', 'NAM' => 'ناميبيا', 'BWA' => 'بوتسوانا',
            'MWI' => 'ملاوي', 'COD' => 'الكونغو', 'COG' => 'الكونغو', 'CIV' => 'ساحل العاج',
            'GIN' => 'غينيا', 'GNB' => 'غينيا بيساو', 'GNQ' => 'غينيا الاستوائية', 'SLE' => 'سيراليون',
            'LBR' => 'ليبيريا', 'GMB' => 'غامبيا', 'SEN' => 'السنغال', 'TCD' => 'تشاد',
            'NER' => 'النيجر', 'MLI' => 'مالي', 'BFA' => 'بوركينا فاسو', 'BEN' => 'بنين',
            'TGO' => 'توغو', 'CMR' => 'الكاميرون', 'GBR' => 'المملكة المتحدة', 'IRL' => 'أيرلندا',
            'FRA' => 'فرنسا', 'DEU' => 'ألمانيا', 'ITA' => 'إيطاليا', 'ESP' => 'إسبانيا',
            'PRT' => 'البرتغال', 'NLD' => 'هولندا', 'BEL' => 'بلجيكا', 'CHE' => 'سويسرا',
            'AUT' => 'النمسا', 'SWE' => 'السويد', 'NOR' => 'النرويج', 'DNK' => 'الدنمارك',
            'FIN' => 'فنلندا', 'POL' => 'بولندا', 'ROU' => 'رومانيا', 'GRC' => 'اليونان',
            'CYP' => 'قبرص', 'RUS' => 'روسيا', 'UKR' => 'أوكرانيا', 'CZE' => 'التشيك',
            'SVK' => 'سلوفاكيا', 'HUN' => 'المجر', 'SRB' => 'صربيا', 'HRV' => 'كرواتيا',
            'BIH' => 'البوسنة والهرسك', 'BGR' => 'بلغاريا', 'ALB' => 'ألبانيا', 'XKX' => 'كوسوفو',
            'RKS' => 'كوسوفو', 'USA' => 'الولايات المتحدة', 'CAN' => 'كندا', 'MEX' => 'المكسيك',
            'BRA' => 'البرازيل', 'ARG' => 'الأرجنتين', 'COL' => 'كولومبيا', 'VEN' => 'فنزويلا',
            'AUS' => 'أستراليا', 'NZL' => 'نيوزيلندا',
        ];
    }
}
