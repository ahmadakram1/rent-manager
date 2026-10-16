<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use App\Services\ReceiptPdfService;
use App\Support\PropertyScope;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends Controller
{
    public function show(Receipt $receipt): Response
    {
        PropertyScope::authorizeReceipt($receipt);
        $receipt->load(['payment.checks', 'deposit.checks']);
        $checks = $receipt->payment?->checks ?? $receipt->deposit?->checks ?? collect();
        if (($receipt->kind ?: 'collection') === 'exchange' && $receipt->check_id) {
            $checks = $checks->where('id', $receipt->check_id)->values();
        }

        return Inertia::render('Receipts/Show', [
            'receipt' => [
                'id' => $receipt->id,
                'kind' => $receipt->kind ?: 'collection',
                'title' => ($receipt->kind ?: 'collection') === 'refund' ? 'سند إرجاع تأمين' : 'سند قبض',
                'received_label' => ($receipt->kind ?: 'collection') === 'refund' ? 'استلم المستأجر' : 'استلمنا من',
                'number' => $receipt->formattedNumber(),
                'amount' => (string) $receipt->amount,
                'issued_on' => $receipt->issued_on->toDateString(),
                'payer_name' => $receipt->payer_name,
                'property_name' => $receipt->property_name,
                'unit_label' => $receipt->unit_label,
                'method_label' => $receipt->method_label,
                'checks' => $checks->map(fn ($check) => [
                    'number' => $check->number,
                    'bank' => $check->bank,
                    'amount' => ($receipt->kind ?: 'collection') === 'exchange' ? (string) $receipt->amount : (string) $check->amount,
                    'due_on' => $check->due_on->toDateString(),
                ])->values(),
                'check_number' => $receipt->check_number,
                'check_due_on' => $receipt->check_due_on?->toDateString(),
                'coverage' => $receipt->displayCoverage(),
                'notes' => $receipt->notes,
                'signatures' => array_values(array_filter([
                    $receipt->payer_signature_path ? 'payer' : null,
                    $receipt->signature_path ? 'receiver' : null,
                    $receipt->accountant_signature_path ? 'accountant' : null,
                ])),
            ],
        ]);
    }

    public function signature(Receipt $receipt, ?string $role = 'receiver'): StreamedResponse
    {
        PropertyScope::authorizeReceipt($receipt);
        $path = match ($role) {
            'payer' => $receipt->payer_signature_path,
            'accountant' => $receipt->accountant_signature_path,
            default => $receipt->signature_path,
        };

        abort_unless(
            is_string($path) && preg_match('/^signatures\/[A-Za-z0-9-]+-(payer|receiver|accountant)\.png$/', $path) && Storage::disk('local')->exists($path),
            404,
        );

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function download(Receipt $receipt, ReceiptPdfService $pdfs)
    {
        PropertyScope::authorizeReceipt($receipt);

        return $this->pdfResponse($receipt, $pdfs, 'attachment');
    }

    public function print(Receipt $receipt, ReceiptPdfService $pdfs)
    {
        PropertyScope::authorizeReceipt($receipt);
        $data = $pdfs->viewData($receipt);
        $data['signatures'] = array_map(function (array $sign) use ($receipt) {
            return [
                'label_ar' => $sign['label_ar'],
                'label_en' => $sign['label_en'],
                'role' => $sign['role'],
                'path' => $sign['path'],
                'url' => $sign['path']
                    ? route('receipts.signature', ['receipt' => $receipt, 'role' => $sign['role']])
                    : null,
            ];
        }, $data['signatures']);

        return response()->view('receipts.print', $data);
    }

    private function pdfResponse(Receipt $receipt, ReceiptPdfService $pdfs, string $disposition)
    {
        $binary = $pdfs->render($receipt);
        $name = 'سند-قبض-'.$receipt->formattedNumber().'.pdf';
        $fallback = 'receipt-'.$receipt->formattedNumber().'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($name),
        ]);
    }
}
