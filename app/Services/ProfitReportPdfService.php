<?php

namespace App\Services;

use Carbon\Carbon;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

class ProfitReportPdfService
{
    /**
     * @param  array{rows: array<int, array<string, mixed>>, totals: array{income: string, expenses: string, services: string, net: string}}  $report
     */
    public function render(string $from, string $to, array $report): string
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
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_header' => 0,
            'margin_footer' => 0,
            'directionality' => 'rtl',
            'default_font' => 'xbriyaz',
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'fontdata' => $fontData + [
                'xbriyaz' => [
                    'R' => 'XBRiyaz.ttf',
                    'B' => 'XBRiyaz.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'tempDir' => $directory,
        ]);
        $pdf->SetDirectionality('rtl');
        $pdf->useSubstitutions = true;
        $pdf->backupSubsFont = ['dejavusans'];
        $pdf->SetTitle('تقرير الربح');
        $pdf->SetHTMLHeader('');
        $pdf->SetHTMLFooter('');

        $html = view('profit.pdf', $this->viewData($from, $to, $report))->render();
        $pdf->WriteHTML($html);

        return $pdf->Output('', 'S');
    }

    /**
     * @param  array{rows: array<int, array<string, mixed>>, totals: array{income: string, expenses: string, services: string, net: string}}  $report
     * @return array<string, mixed>
     */
    public function viewData(string $from, string $to, array $report): array
    {
        $rows = array_map(function (array $row): array {
            return [
                'name' => (string) $row['name'],
                'income' => $this->money((string) $row['income']),
                'expenses' => $this->money((string) $row['expenses'], true),
                'expense_lines' => array_map(fn (array $line): array => [
                    'date' => $this->slash((string) $line['date']),
                    'title' => (string) $line['title'],
                    'amount' => $this->money((string) $line['amount']),
                ], $row['expense_lines']),
                'services' => $this->money((string) $row['services'], true),
                'service_lines' => array_map(fn (array $line): array => [
                    'title' => (string) $line['title'],
                    'amount' => $this->money((string) $line['amount']),
                ], $row['service_lines']),
                'net' => $this->money((string) $row['net']),
            ];
        }, $report['rows']);

        $totals = $report['totals'];

        return [
            'from' => $this->slash($from),
            'to' => $this->slash($to),
            'rows' => $rows,
            'totals' => [
                'income' => $this->money($totals['income']),
                'expenses' => $this->money($totals['expenses'], true),
                'services' => $this->money($totals['services'], true),
                'net' => $this->money($totals['net']),
            ],
        ];
    }

    private function slash(string $date): string
    {
        return Carbon::parse($date, 'Asia/Dubai')->format('d/m/Y');
    }

    private function money(string $amount, bool $deduct = false): string
    {
        $normalized = bcadd($amount, '0', 2);
        $negative = str_starts_with($normalized, '-');
        $digits = ltrim($normalized, '-');
        [$whole, $fraction] = array_pad(explode('.', $digits, 2), 2, '00');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole) ?? $whole;
        $text = $whole.'.'.$fraction.' '.(string) config('rent.currency');

        if ($deduct || $negative) {
            return '− '.$text;
        }

        return $text;
    }
}
