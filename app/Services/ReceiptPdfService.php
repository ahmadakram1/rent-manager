<?php

namespace App\Services;

use App\Models\Receipt;
use App\Support\PrintDocument;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

class ReceiptPdfService
{
    public function render(Receipt $receipt): string
    {
        $directory = storage_path('app/mpdf');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 10,
            'directionality' => 'ltr',
            'default_font' => 'xbriyaz',
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'fontdata' => $fontData + [
                'xbriyaz' => [
                    'R' => 'XBRiyaz.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'tempDir' => $directory,
        ]);
        $pdf->useSubstitutions = true;
        $pdf->backupSubsFont = ['xbriyaz'];

        $html = view('receipts.pdf', $this->viewData($receipt))->render();

        $pdf->WriteHTML($html);

        return $pdf->Output('', 'S');
    }

    public function viewData(Receipt $receipt): array
    {
        $receipt->loadMissing(['payment.checks', 'deposit.checks']);
        $issued = $receipt->issued_on;
        $currency = (string) config('rent.currency');
        $normalized = bcadd((string) $receipt->amount, '0', 2);
        $amount = str_ends_with($normalized, '.00')
            ? number_format((int) $normalized)
            : number_format((float) $normalized, 2);
        $money = fn (string $figure): string => trim($figure.' '.$currency);
        $exchange = ($receipt->kind ?: 'collection') === 'exchange';
        $checkRows = $receipt->payment?->checks ?? $receipt->deposit?->checks ?? collect();
        if ($exchange && $receipt->check_id) {
            $checkRows = $checkRows->where('id', $receipt->check_id)->values();
        }
        $checks = $checkRows->map(fn ($check) => [
            'number' => $check->number,
            'bank' => $check->bank ?: '—',
            'amount' => $money(number_format((float) ($exchange ? $receipt->amount : $check->amount), 2)),
            'due' => $this->numericDate($check->due_on),
        ])->all();

        if ($checks === [] && $receipt->check_number) {
            $checks[] = [
                'number' => $receipt->check_number,
                'bank' => '—',
                'amount' => $money(number_format((float) $receipt->amount, 2)),
                'due' => $receipt->check_due_on ? $this->numericDate($receipt->check_due_on) : '—',
            ];
        }

        $kind = $receipt->kind ?: 'collection';
        $copy = $this->kindCopy($kind);

        return [
            'number' => $receipt->formattedNumber(),
            'amount' => $money($amount),
            'property' => $this->shown($receipt->property_name),
            'en' => [
                'kicker' => PrintDocument::officeEn(),
                'title' => $copy['title_en'],
                'number_label' => 'Receipt no.',
                'amount_label' => 'Amount',
                'property_label' => 'Property',
                'coverage_label' => 'Coverage',
                'notes_label' => 'Notes',
                'footer' => $copy['footer_en'],
            ],
            'ar' => [
                'kicker' => PrintDocument::officeAr(),
                'title' => $copy['title_ar'],
                'number_label' => 'رقم السند',
                'amount_label' => 'المبلغ',
                'property_label' => 'العقار',
                'coverage_label' => 'وذلك عن',
                'notes_label' => 'ملاحظات',
                'footer' => $copy['footer_ar'],
            ],
            'fields' => [
                [
                    'en_label' => 'Date',
                    'ar_label' => 'التاريخ',
                    'value' => $this->numericDate($issued),
                ],
                [
                    'en_label' => $copy['payer_en'],
                    'ar_label' => $copy['payer_ar'],
                    'value' => $this->shown($receipt->payer_name),
                ],
                [
                    'en_label' => 'Unit',
                    'ar_label' => 'الوحدة',
                    'value' => $this->shown($receipt->unit_label),
                ],
                [
                    'en_label' => $copy['method_en'],
                    'ar_label' => $copy['method_ar'],
                    'value' => $this->shown($receipt->method_label),
                ],
            ],
            'checks' => $checks,
            'coverage' => $kind === 'exchange'
                ? $receipt->displayCoverage()
                : $this->coverageValue((string) $receipt->coverage),
            'notes' => $receipt->notes,
            'signatures' => [
                $this->signatureSlot($copy['sign_payer_ar'], $copy['sign_payer_en'], 'payer', $receipt->payer_signature_path),
                $this->signatureSlot($copy['sign_receiver_ar'], $copy['sign_receiver_en'], 'receiver', $receipt->signature_path),
                $this->signatureSlot('توقيع المحاسب', 'Accountant', 'accountant', $receipt->accountant_signature_path),
            ],
        ];
    }

    /**
     * @return array{title_ar: string, title_en: string, payer_ar: string, payer_en: string, method_ar: string, method_en: string, sign_payer_ar: string, sign_payer_en: string, sign_receiver_ar: string, sign_receiver_en: string, footer_ar: string, footer_en: string}
     */
    private function kindCopy(string $kind): array
    {
        $collection = [
            'title_ar' => 'سند قبض',
            'title_en' => 'Receipt',
            'payer_ar' => 'استلمنا من',
            'payer_en' => 'Received from',
            'method_ar' => 'طريقة القبض',
            'method_en' => 'Payment method',
            'sign_payer_ar' => 'توقيع المسلم',
            'sign_payer_en' => 'Payer',
            'sign_receiver_ar' => 'توقيع المستلم',
            'sign_receiver_en' => 'Receiver',
            'footer_ar' => 'سند إلكتروني ينزل فور القبض.',
            'footer_en' => 'Electronic receipt issued upon collection.',
        ];

        return match ($kind) {
            'deposit' => [
                ...$collection,
                'title_ar' => 'سند قبض تأمين',
                'title_en' => 'Deposit Receipt',
            ],
            'refund' => [
                'title_ar' => 'سند إرجاع',
                'title_en' => 'Refund Receipt',
                'payer_ar' => 'استلم المستأجر',
                'payer_en' => 'Received by tenant',
                'method_ar' => 'طريقة التسليم',
                'method_en' => 'Handover method',
                'sign_payer_ar' => 'توقيع المستأجر',
                'sign_payer_en' => 'Payer',
                'sign_receiver_ar' => 'توقيع المسلّم',
                'sign_receiver_en' => 'Receiver',
                'footer_ar' => 'سند إلكتروني ينزل فور الإرجاع.',
                'footer_en' => 'Electronic receipt issued upon refund.',
            ],
            'exchange' => [
                ...$collection,
                'title_ar' => 'نقد بدل الشيك',
                'title_en' => 'Cash in Lieu of Check',
            ],
            default => $collection,
        };
    }

    private function numericDate($date): string
    {
        return $date->copy()->timezone('Asia/Dubai')->format('d/m/Y');
    }

    private function coverageValue(string $coverage): string
    {
        $coverage = trim($coverage);
        if ($coverage === '') {
            return '—';
        }

        $map = $this->monthMap();
        uksort($map, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $names = implode('|', array_map(
            fn (string $name): string => preg_quote($name, '/'),
            array_keys($map),
        ));

        $text = preg_replace_callback(
            '/(?<!\d)(\d{1,2})\s+(?<!\p{L})('.$names.')(?!\p{L})\s+(\d{4})(?!\d)/u',
            function (array $match) use ($map): string {
                $day = (int) $match[1];
                $month = $map[$match[2]] ?? null;
                if ($month === null || $day < 1 || $day > 31) {
                    return $match[0];
                }

                return sprintf('%02d/%02d/%04d', $day, $month, (int) $match[3]);
            },
            $coverage,
        );

        $text = preg_replace_callback(
            '/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/',
            function (array $match): string {
                $month = (int) $match[2];
                $day = (int) $match[3];
                if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
                    return $match[0];
                }

                return sprintf('%02d/%02d/%04d', $day, $month, (int) $match[1]);
            },
            $text ?? $coverage,
        );

        $text = preg_replace_callback(
            '/(?<!\p{L})('.$names.')(?!\p{L})\s+(\d{4})(?!\d)/u',
            function (array $match) use ($map): string {
                $month = $map[$match[1]] ?? null;
                if ($month === null) {
                    return $match[0];
                }

                return sprintf('%02d/%04d', $month, (int) $match[2]);
            },
            $text ?? $coverage,
        );

        $text = preg_replace(
            '/(\d{2}\/\d{4})\s*،\s*(?=\d{2}\/\d{4})/u',
            '$1, ',
            $text ?? $coverage,
        );

        $ranged = preg_replace(
            '/^(?:من\s+)?(\d{2}\/\d{2}\/\d{4})\s*(?:إلى|الى|to|until|till|through|–|—|-)\s*(\d{2}\/\d{2}\/\d{4})$/u',
            '$1 – $2',
            $text ?? $coverage,
        );

        return $ranged ?? $coverage;
    }

    /**
     * @return array<string, int>
     */
    private function monthMap(): array
    {
        return [
            'يناير' => 1,
            'فبراير' => 2,
            'مارس' => 3,
            'أبريل' => 4,
            'ابريل' => 4,
            'مايو' => 5,
            'يونيو' => 6,
            'يوليو' => 7,
            'أغسطس' => 8,
            'اغسطس' => 8,
            'سبتمبر' => 9,
            'أكتوبر' => 10,
            'اكتوبر' => 10,
            'نوفمبر' => 11,
            'ديسمبر' => 12,
            'January' => 1,
            'February' => 2,
            'March' => 3,
            'April' => 4,
            'May' => 5,
            'June' => 6,
            'July' => 7,
            'August' => 8,
            'September' => 9,
            'October' => 10,
            'November' => 11,
            'December' => 12,
        ];
    }

    private function shown(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '—' : $value;
    }

    private function signatureSlot(string $labelAr, string $labelEn, string $role, ?string $path): array
    {
        $file = ($path && is_file(Storage::disk('local')->path($path)))
            ? str_replace('\\', '/', Storage::disk('local')->path($path))
            : null;

        return [
            'label_ar' => $labelAr,
            'label_en' => $labelEn,
            'role' => $role,
            'path' => $file,
        ];
    }
}
