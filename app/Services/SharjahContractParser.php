<?php

namespace App\Services;

use App\Enums\Emirate;
use App\Exceptions\ContractUnreadableException;
use App\Support\Nationalities;
use DateTimeImmutable;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

class SharjahContractParser
{
    /**
     * @return array<string, mixed>
     */
    public function parseFile(string $path): array
    {
        try {
            $binary = (new PdfUnlock)->unlock((string) file_get_contents($path));
            $config = new Config;
            $config->setIgnoreEncryption(true);
            $text = (new Parser([], $config))->parseContent($binary)->getText();
        } catch (Throwable) {
            throw new ContractUnreadableException('تعذّر فتح ملف العقد.');
        }

        if (str_contains($text, 'dari.ae') || str_contains($text, 'Number of Payments')) {
            return (new AbuDhabiContractParser)->parseText($text);
        }

        if (str_contains($text, 'TASDEEQ.AE') || str_contains($text, 'Ajman Municipality') || str_contains($text, 'Rent(Yearly)')) {
            return (new AjmanContractParser)->parseText($text);
        }

        return $this->parseText($text);
    }

    /**
     * @return array<string, mixed>
     */
    public function parseText(string $text): array
    {
        $text = str_replace("\r", '', $text);

        if (! str_contains($text, 'Contract No.') || ! str_contains($text, 'Tenant Details') || ! str_contains($text, 'Start Date')) {
            $detected = Emirate::detect($text);
            if ($detected !== null && ! in_array($detected, [Emirate::Sharjah, Emirate::AbuDhabi, Emirate::Ajman], true)) {
                throw new ContractUnreadableException('لا يوجد قارئ آلي لعقود '.$detected->label().'. القراءة متاحة لعقود الشارقة وأبوظبي (داري) وعجمان (تصديق) فقط.');
            }

            throw new ContractUnreadableException('تعذّر قراءة العقد. الملف يجب أن يكون PDF لعقد إيجار من الشارقة أو أبوظبي أو عجمان.');
        }

        $tenantAt = mb_stripos($text, 'Tenant Details');
        $lessorText = mb_substr($text, 0, $tenantAt === false ? 0 : $tenantAt);
        $tenantText = mb_substr($text, $tenantAt === false ? 0 : $tenantAt);

        $start = $this->date($this->field($text, '/Start Date\s+(\d{2}-\d{2}-\d{4})/'));
        $end = $this->date($this->field($text, '/End Date\s+(\d{2}-\d{2}-\d{4})/'));
        $annual = $this->money($this->field($text, '/Annual Rent\s+([\d,]+(?:\.\d+)?)/'));
        $total = $this->money($this->field($text, '/Total Rent Amount\s+([\d,]+(?:\.\d+)?)/'));
        $rentBasis = $annual ?? $total;
        $unitNumber = $this->clean($this->field($text, '/Unit No\.\s+(\S+)/'));
        $tenantName = $this->personName($tenantText);

        $missing = [];
        if ($this->field($text, '/Contract No\.\s+(\d+)/') === null) {
            $missing[] = 'رقم العقد';
        }
        if ($start === null) {
            $missing[] = 'تاريخ البداية';
        }
        if ($end === null) {
            $missing[] = 'تاريخ النهاية';
        }
        if ($rentBasis === null) {
            $missing[] = 'قيمة الإيجار';
        }
        if ($tenantName === null) {
            $missing[] = 'اسم المستأجر';
        }
        if ($unitNumber === null || $unitNumber === '-') {
            $missing[] = 'رقم الوحدة';
        }

        if ($missing !== []) {
            throw new ContractUnreadableException('العقد ناقص: '.implode('، ', $missing).'. لم يُحفظ شيء.');
        }

        $dueDay = (int) substr((string) $start, 8, 2);
        $dueAdjusted = $dueDay > 28;
        if ($dueAdjusted) {
            $dueDay = 28;
        }

        $government = $this->clean($this->field($text, '/Government No\.\s+(\S+)/'));
        $propertyNo = $this->clean($this->field($text, '/Property No\.\s+(\S+)/'));

        return [
            'contract_number' => $this->field($text, '/Contract No\.\s+(\d+)/'),
            'issue_date' => $this->date($this->field($text, '/Issue Date\s+(\d{2}-\d{2}-\d{4})/')),
            'start_date' => $start,
            'end_date' => $end,
            'grace_days' => $this->integer($this->field($text, '/Grace Period\s+(\d+)/')),
            'total_rent' => $total,
            'annual_rent' => $annual,
            'monthly_rent' => bcdiv((string) $rentBasis, '12', 2),
            'rent_from_total' => $annual === null,
            'due_day' => $dueDay,
            'due_day_adjusted' => $dueAdjusted,
            'payment_method' => $this->field($text, '/Payment Method\s+([A-Za-z]+)/'),
            'payment_count' => $this->integer($this->field($text, '/No\. of Payments\s+(\d+)/')),
            'occupants' => $this->integer($this->field($text, '/No\. of Occupants\s+(\d+)/')),
            'residence' => $this->field($text, '/Residence Type\s+([A-Za-z]+)/'),
            'multiple_rent' => strcasecmp((string) $this->field($text, '/Multiple Rent Amount\s+(yes|no)/i'), 'yes') === 0,
            'tenant' => $this->party($tenantText, $tenantName),
            'lessor' => $this->party($lessorText, $this->personName($lessorText)),
            'property' => [
                'emirate' => Emirate::detect($text)?->value,
                'city' => $this->place($this->field($text, '/City\s+([A-Z][A-Z ]+?)(?:\s{2,}|\t|\s+[^\x00-\x7F]|$)/'), $this->cities()),
                'suburb' => $this->place($this->field($text, '/Suburb\s+([A-Z][A-Z ]+?)(?:\s{2,}|\t|\s+[^\x00-\x7F]|$)/'), $this->areas()),
                'area' => $this->place($this->field($text, '/\bArea\s+([A-Z][A-Z ]+?)(?:\s{2,}|\t|\s+[^\x00-\x7F]|$)/'), $this->areas()),
                'city_raw' => $this->clean($this->field($text, '/City\s+([A-Z][A-Z ]+?)(?:\s{2,}|\t|\s+[^\x00-\x7F]|$)/')),
                'municipality' => $this->municipality($this->field($text, '/Municipality\s+([A-Za-z ]+?)(?:\s{2,}|\t|\s+[^\x00-\x7F]|$)/')),
                'sector' => null,
                'street' => null,
                'plot_address' => null,
                'deed_no' => $this->clean($this->field($text, '/Title Deed No\.\s+(\S+)/')),
                'deed_date' => $this->date($this->field($text, '/Title Deed Date\s+(\d{2}-\d{2}-\d{4})/')),
                'government_no' => $government === '-' ? null : $government,
                'property_no' => $propertyNo === '-' ? null : $propertyNo,
            ],
            'unit' => [
                'number' => $unitNumber,
                'type' => $this->field($text, '/Unit Type\s+([A-Za-z]+)/') ?? '',
                'sqm' => $this->clean($this->field($text, '/Area \(Square Meter\)\s+([\d.]+)/')),
                'rooms' => $this->integer($this->field($text, '/No\. of Rooms\s+(\d+)/')),
                'sewa' => $this->clean($this->field($text, '/Sewa Premise No\.\s+(\d+)/')),
            ],
        ];
    }

    /**
     * @return array{name: ?string, phone: ?string, email: ?string, national_id: ?string, unified_no: ?string, nationality: ?string}
     */
    private function party(string $section, ?string $name): array
    {
        $email = $this->field($section, '/Email\s+([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i');
        $unified = $this->clean($this->field($section, '/Unified No\.\s+(\S+)/'));

        return [
            'name' => $name,
            'phone' => $this->phone($this->field($section, '/Mobile No\.\s+(\d+)/')),
            'email' => $email,
            'national_id' => $this->field($section, '/\b(784\d{12})\b/'),
            'unified_no' => $unified === '-' ? null : $unified,
            'nationality' => Nationalities::fromSection($section) ?: null,
        ];
    }

    private function personName(string $section): ?string
    {
        if (! preg_match('/Name\s+(.*?)EID No/s', $section, $match)) {
            return null;
        }

        $lines = preg_split('/\R/u', $match[1]) ?: [];
        $parts = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && preg_match('/^[A-Z][A-Z \'-]+$/', $line) === 1) {
                $parts[] = $line;
            }
        }

        $words = preg_split('/\s+/', trim(implode(' ', $parts))) ?: [];
        $words = array_values(array_filter($words, fn (string $word) => $word !== ''));
        $count = count($words);

        for ($length = intdiv($count, 2); $length >= 1; $length--) {
            if (array_slice($words, -$length) === array_slice($words, -$length * 2, $length)) {
                $words = array_slice($words, 0, $count - $length);
                break;
            }
        }

        if ($words === []) {
            return null;
        }

        return mb_convert_case(mb_strtolower(implode(' ', $words), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    private function field(string $text, string $pattern): ?string
    {
        if (preg_match($pattern, $text, $match) !== 1) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $match[1]) ?? '');

        return $value === '' ? null : $value;
    }

    private function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!d-m-Y', $value);

        if ($date === false || $date->format('d-m-Y') !== $value) {
            return null;
        }

        return $date->format('Y-m-d');
    }

    private function money(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $number = str_replace(',', '', $value);

        if (! is_numeric($number) || (float) $number <= 0) {
            return null;
        }

        return bcadd($number, '0', 2);
    }

    private function integer(?string $value): ?int
    {
        if ($value === null || preg_match('/^\d+$/', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }

    private function phone(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00971')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '971') && strlen($digits) >= 12) {
            $digits = '0'.substr($digits, 3);
        }

        return $digits;
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function place(?string $value, array $map): ?string
    {
        if ($value === null) {
            return null;
        }

        $key = strtoupper(trim(preg_replace('/\s+/', ' ', $value) ?? ''));

        return $map[$key] ?? mb_convert_case(mb_strtolower($value, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    private function municipality(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $key = strtoupper($value);

        if (str_contains($key, 'KHOR')) {
            return 'بلدية مدينة خورفكان';
        }

        if (str_contains($key, 'SHARJAH')) {
            return 'بلدية الشارقة';
        }

        return trim($value);
    }

    /**
     * @return array<string, string>
     */
    private function cities(): array
    {
        return [
            'KHOR FAKKAN' => 'خورفكان',
            'KHORFAKKAN' => 'خورفكان',
            'KHOR FAKAN' => 'خورفكان',
            'SHARJAH' => 'الشارقة',
            'DUBAI' => 'دبي',
            'AJMAN' => 'عجمان',
            'AL AIN' => 'العين',
            'ABU DHABI' => 'أبوظبي',
            'KALBA' => 'كلباء',
            'DIBBA AL HISN' => 'دبا الحصن',
            'AL DHAID' => 'الذيد',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function areas(): array
    {
        return [
            'AL KHALDIA' => 'الخالدية',
            'AL KHALIDIYA' => 'الخالدية',
            'HAY AL SHARG' => 'حي الشرق',
            'HAY AL SHARQ' => 'حي الشرق',
        ];
    }
}
