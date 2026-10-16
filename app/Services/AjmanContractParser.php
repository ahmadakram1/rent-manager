<?php

namespace App\Services;

use App\Enums\Emirate;
use App\Exceptions\ContractUnreadableException;
use App\Support\Nationalities;
use DateTimeImmutable;

class AjmanContractParser
{
    /**
     * @return array<string, mixed>
     */
    public function parseText(string $text): array
    {
        $text = str_replace("\r", '', $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;
        $text = iconv('UTF-8', 'UTF-8//IGNORE', $text) ?: $text;

        $unitAt = stripos($text, 'Leased Unit Details');
        $startAt = stripos($text, 'Start date');
        $tenantText = $unitAt === false ? $text : substr($text, 0, $unitAt);
        $lessorText = $unitAt === false ? '' : substr($text, $unitAt, $startAt === false ? 800 : max(0, $startAt - $unitAt));

        $start = $this->date($this->field($text, '/Start date\s+(\d{1,2}-[A-Za-z]{3}-\d{4})/'));
        $end = $this->date($this->field($text, '/End Date\s+(\d{1,2}-[A-Za-z]{3}-\d{4})/'));
        $annual = $this->money($this->field($text, '/Rent\(Yearly\)\s+([\d,]+(?:\.\d+)?)/'));
        $total = $this->money($this->field($text, '/Total Rent\s+([\d,]+(?:\.\d+)?)/'));
        $rentBasis = $annual ?? $total;
        $tenant = $this->party($tenantText);
        $unitNumber = $this->clean($this->field($text, '/Unit\s+(\d+)/'));
        $contractNumber = $this->clean($this->field($text, '/Application No\s+(\S+)/'));

        $missing = [];
        if ($contractNumber === null) {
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

        $district = $this->place($this->field($text, '/District\s+([A-Za-z]+(?:\s+\d+)?)/'));
        $sector = $this->sector($this->field($text, '/Sector\s+([A-Za-z][A-Za-z ]+?)(?:\s{2,}|\t)/'));
        $space = $this->clean($this->field($text, '/Space\s+([\d.]+)/'));
        $spaceValue = is_numeric((string) $space) ? (float) $space : 0;

        return [
            'contract_number' => $contractNumber,
            'issue_date' => $this->date($this->field($text, '/(\d{1,2}-[A-Za-z]{3}-\d{4})\s+Issued On/')),
            'start_date' => $start,
            'end_date' => $end,
            'grace_days' => null,
            'total_rent' => $total,
            'annual_rent' => $rentBasis,
            'monthly_rent' => bcdiv((string) $rentBasis, '1', 2),
            'rent_from_total' => $annual === null,
            'due_day' => $dueDay,
            'due_day_adjusted' => $dueAdjusted,
            'payment_method' => null,
            'payment_count' => 1,
            'payments_assumed' => true,
            'security' => $this->money($this->field($text, '/Security\s+([\d,]+(?:\.\d+)?)/')),
            'occupants' => null,
            'residence' => 'residential',
            'multiple_rent' => false,
            'tenant' => $tenant,
            'lessor' => $this->party($lessorText),
            'property' => [
                'name' => $district ? 'عمارة '.$district : 'شقة '.$unitNumber,
                'emirate' => Emirate::Ajman->value,
                'city' => 'عجمان',
                'suburb' => $district,
                'area' => $district ?: 'عجمان',
                'city_raw' => 'Ajman',
                'municipality' => 'بلدية عجمان',
                'sector' => $sector,
                'street' => null,
                'plot_address' => $this->clean($this->field($text, '/Parcel\s+(\d+)/')),
                'deed_no' => null,
                'deed_date' => null,
                'government_no' => $this->clean($this->field($text, '/Plot\s+(\d+)/')),
                'property_no' => null,
            ],
            'unit' => [
                'number' => $unitNumber,
                'type' => strtolower((string) ($this->field($text, '/Property Type\s+([A-Za-z]+)/') ?? 'flat')),
                'sqm' => $spaceValue >= 10 ? $space : null,
                'rooms' => $this->integer($this->field($text, '/Room\s+(\d+)/')),
                'sewa' => $this->clean($this->field($text, '/Fewa Number\s+(\d+)/')),
                'floor' => $this->clean($this->field($text, '/Floor\s+(\d+)/')),
                'sewage' => $this->clean($this->field($text, '/Sewarage Number\s+(\d+)/')),
                'measure_raw' => ($space !== null && $spaceValue < 10) ? $space : null,
            ],
        ];
    }

    /**
     * @return array{name: ?string, phone: ?string, email: ?string, national_id: ?string, unified_no: ?string, nationality: ?string, passport: ?string}
     */
    private function party(string $section): array
    {
        $eid = $this->field($section, '/Emirates ID\s+([0-9\-]+)/');
        $digits = preg_replace('/\D/', '', (string) $eid) ?? '';

        return [
            'name' => $this->personName($section),
            'phone' => $this->phone($this->field($section, '/Mobile number\s+(\d+)/')),
            'email' => null,
            'national_id' => strlen($digits) >= 15 ? substr($digits, 0, 15) : null,
            'unified_no' => null,
            'nationality' => Nationalities::match((string) $this->field($section, '/Nationality\s+([A-Za-z][A-Za-z ]+)/')) ?: null,
            'passport' => $this->clean($this->field($section, '/Passport number\s+([A-Z0-9]+)/')),
        ];
    }

    private function personName(string $section): ?string
    {
        $end = stripos($section, 'Nationality');
        $block = $end === false ? $section : substr($section, 0, $end);
        if (! preg_match('/Name\s+(.*)$/s', $block, $match)) {
            return null;
        }

        preg_match_all('/\b[A-Z]{2,}\b/', $match[1], $found);
        $words = array_values(array_filter($found[0] ?? [], fn (string $word) => $word !== 'NAME'));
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

    private function place(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $key = strtoupper(trim(preg_replace('/\s+/', ' ', $value) ?? ''));

        return [
            'NAKHEEL 1' => 'النخيل 1',
            'NAKHEEL 2' => 'النخيل 2',
        ][$key] ?? $value;
    }

    private function sector(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $key = strtoupper(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
        if (str_contains($key, 'CITY CENTER')) {
            return 'وسط المدينة';
        }

        return $value;
    }

    private function field(string $text, string $pattern): ?string
    {
        if (preg_match($pattern, $text, $match) !== 1) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $match[1]) ?? '');

        return $value === '' ? null : $value;
    }

    private function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!d-M-Y', $value);

        return $date === false ? null : $date->format('Y-m-d');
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
}
