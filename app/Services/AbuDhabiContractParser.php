<?php

namespace App\Services;

use App\Enums\Emirate;
use App\Exceptions\ContractUnreadableException;
use App\Support\Nationalities;
use DateTimeImmutable;

class AbuDhabiContractParser
{
    /**
     * @return array<string, mixed>
     */
    public function parseText(string $text): array
    {
        $text = str_replace("\r", '', $text);
        $start = $this->date($this->field($text, '/Start Date\s*(\d{4}-\d{2}-\d{2})/'));
        $end = $this->date($this->field($text, '/End Date\s*(\d{4}-\d{2}-\d{2})/'));
        $annual = $this->money($this->field($text, '/Annual Rent\s*([\d,]+(?:\.\d+)?)/'));
        $value = $this->money($this->field($text, '/Contract Value\s*([\d,]+(?:\.\d+)?)/'));
        $rentBasis = $annual ?? $value;
        $payments = max(1, min(12, $this->integer($this->field($text, '/Number of Payments\s*(\d+)/')) ?? 1));
        $tenantAt = mb_stripos($text, 'SECOND PARTY');
        $unitsAt = mb_stripos($text, 'UNITS DETAILS');
        $lessorText = mb_substr($text, 0, $tenantAt === false ? 0 : $tenantAt);
        $tenantLength = $unitsAt === false || $tenantAt === false ? null : $unitsAt - $tenantAt;
        $tenantText = mb_substr($text, $tenantAt === false ? 0 : $tenantAt, $tenantLength);
        $unitText = $unitsAt === false ? '' : mb_substr($text, $unitsAt, 1200);
        $tenant = $this->party($tenantText);
        $propertyNo = $this->clean($this->field($text, '/Property No\.\s*([A-Z0-9]+)/'));
        $unitNumber = $this->unitNumber($unitText, $propertyNo);

        $missing = [];
        if ($this->field($text, '/Contract No\.\s*(\d+)/') === null) {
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
        if ($tenant['name'] === null) {
            $missing[] = 'اسم المستأجر';
        }
        if ($unitNumber === null) {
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

        $zone = $this->clean($this->field($text, '/Zone\s*([A-Za-z][A-Za-z ]+)/'));

        return [
            'contract_number' => $this->field($text, '/Contract No\.\s*(\d+)/'),
            'issue_date' => $this->date($this->field($text, '/Issue Date\s*(\d{4}-\d{2}-\d{2})/')),
            'start_date' => $start,
            'end_date' => $end,
            'grace_days' => $this->integer($this->field($text, '/Grace Period\s*(\d+)/')),
            'total_rent' => $value,
            'annual_rent' => $rentBasis,
            'monthly_rent' => bcdiv((string) $rentBasis, (string) $payments, 2),
            'rent_from_total' => $annual === null,
            'due_day' => $dueDay,
            'due_day_adjusted' => $dueAdjusted,
            'payment_method' => $this->paymentMethod($text),
            'payment_count' => $payments,
            'occupants' => $this->integer($this->field($text, '/Number of Occupants\s*(\d+)/')),
            'residence' => $this->field($text, '/Contract Type\s*([A-Za-z]+)/'),
            'multiple_rent' => false,
            'tenant' => $tenant,
            'lessor' => $this->party($lessorText),
            'property' => [
                'emirate' => Emirate::AbuDhabi->value,
                'city' => 'أبوظبي',
                'suburb' => $this->arabicPlace($zone),
                'area' => $this->arabicPlace($zone),
                'city_raw' => 'Abu Dhabi',
                'municipality' => 'بلدية أبوظبي',
                'sector' => $this->clean($this->field($text, '/Sector\s*([A-Z0-9]+)/')),
                'street' => $this->onwani($text),
                'plot_address' => $this->clean($this->field($text, '/Plot Address\s*([0-9][0-9\-]+)/')),
                'deed_no' => null,
                'deed_date' => null,
                'government_no' => $this->clean($this->field($text, '/Plot No\.\s*(\d+)/')),
                'property_no' => $propertyNo,
                'name' => $this->propertyName($text),
            ],
            'unit' => [
                'number' => $unitNumber,
                'type' => strtolower((string) ($this->field($unitText, '/\b(VILLA|APARTMENT|FLAT|SHOP|OFFICE)\b/') ?? 'villa')),
                'sqm' => null,
                'rooms' => null,
                'sewa' => $this->field($unitText, '/\b(\d{10})\b/'),
                'measure_raw' => $this->field($unitText, '/RESIDENTIAL\s+(\d+)/i'),
            ],
        ];
    }

    /**
     * @return array{name: ?string, phone: ?string, email: ?string, national_id: ?string, unified_no: ?string, nationality: ?string}
     */
    private function party(string $section): array
    {
        $lines = preg_split('/\R/u', $section) ?: [];
        $emailParts = [];
        $name = [];
        $seenEid = false;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '*') || str_contains($line, 'http')) {
                continue;
            }
            if (str_ends_with($line, '-') && preg_match('/^[A-Za-z0-9._%+\-]+$/', $line) === 1) {
                $emailParts[] = $line;

                continue;
            }
            if (str_contains($line, '@') || ($emailParts !== [] && preg_match('/^[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/', $line) === 1 && ! str_contains(implode('', $emailParts), '@'))) {
                $emailParts[] = $line;

                continue;
            }
            if ($emailParts !== [] && ! str_contains(implode('', $emailParts), '@')) {
                $emailParts = [];
            }
            if (preg_match('/\b784\d{12}\b/', $line) === 1) {
                $seenEid = true;

                continue;
            }
            if ($seenEid && preg_match('/^[A-Z][A-Z \'-]+$/', $line) === 1) {
                $name[] = $line;
            }
        }

        $email = null;
        if ($emailParts !== []) {
            $joined = implode('', $emailParts);
            if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $joined, $match) === 1) {
                $email = strtolower($match[0]);
            }
        }

        return [
            'name' => $name === [] ? null : mb_convert_case(mb_strtolower(implode(' ', $name), 'UTF-8'), MB_CASE_TITLE, 'UTF-8'),
            'phone' => $this->phone($this->field($section, '/\b(971\d{8,10})\b/')),
            'email' => $email,
            'national_id' => $this->field($section, '/\b(784\d{12})\b/'),
            'unified_no' => null,
            'nationality' => Nationalities::fromSection($section) ?: null,
        ];
    }

    private function unitNumber(string $section, ?string $propertyNo): ?string
    {
        if ($propertyNo && preg_match('/'.preg_quote($propertyNo, '/').'(\d+)/', $section, $match) === 1) {
            return $match[1];
        }

        return '1';
    }

    private function onwani(string $text): ?string
    {
        if (preg_match('/Onwani Address\s*(.*?)(?:Property No\.|Property Registration)/s', $text, $match) !== 1) {
            return null;
        }

        $lines = [];
        foreach (preg_split('/\R/u', $match[1]) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/[A-Za-z0-9]/', $line) !== 1) {
                continue;
            }
            $line = trim((string) preg_replace('/\s*,\s*,/', ', ', preg_replace('/\s+/', ' ', $line)));
            $line = trim((string) preg_replace('/,\s*,/', ', ', $line), " ,\t");
            if ($line !== '') {
                $lines[] = $line;
            }
            if (count($lines) === 3) {
                break;
            }
        }

        $joined = trim(implode(', ', $lines), ' ,');

        return $joined === '' ? null : $joined;
    }

    private function propertyName(string $text): ?string
    {
        if (! preg_match('/Property Name\s*(.*?)(?:Property Type|\*)/s', $text, $match)) {
            return null;
        }

        $lines = [];
        foreach (preg_split('/\R/u', $match[1]) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && preg_match('/[A-Za-z]/', $line) === 1 && ! in_array($line, $lines, true)) {
                $lines[] = $line;
            }
            if (count($lines) === 2) {
                break;
            }
        }

        $name = trim(implode(' ', $lines));

        return $name === '' ? null : $name;
    }

    private function paymentMethod(string $text): ?string
    {
        if (preg_match('/Payment Method\s*([A-Za-z ]+)/', $text, $match) !== 1) {
            return null;
        }

        return trim(preg_replace('/\s+/', ' ', $match[1]) ?? '');
    }

    private function arabicPlace(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $key = strtoupper($value);
        if (str_contains($key, 'MOHAMED BIN ZAYED') || str_contains($key, 'MOHAMMED BIN ZAYED')) {
            return 'مدينة محمد بن زايد';
        }

        return mb_convert_case(mb_strtolower($value, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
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

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function money(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $number = str_replace(',', '', $value);

        return is_numeric($number) && (float) $number > 0 ? bcadd($number, '0', 2) : null;
    }

    private function integer(?string $value): ?int
    {
        return $value !== null && preg_match('/^\d+$/', $value) === 1 ? (int) $value : null;
    }

    private function phone(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';
        if (str_starts_with($digits, '971') && strlen($digits) >= 11) {
            return '0'.substr($digits, 3);
        }

        return $digits === '' ? null : $digits;
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' || $value === '~' ? null : $value;
    }
}
