<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiptSignLinkRequest;
use App\Http\Requests\ReceiptSignatureRequest;
use App\Models\Property;
use App\Models\Receipt;
use App\Models\ReceiptSignLink;
use App\Models\Tenant;
use App\Services\ActivityLogger;
use App\Services\ReceiptPdfService;
use App\Services\ReceiptSignLinkService;
use App\Support\ArabicDate;
use App\Support\PropertyScope;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim((string) $request->input('q'));
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);
        $tenantId = $request->integer('tenant') ?: null;
        if ($tenantId && ! PropertyScope::tenants(Tenant::query()->whereKey($tenantId))->exists()) {
            $tenantId = null;
        }
        $sign = in_array($request->input('sign'), ['unsigned', 'pending', 'signed'], true)
            ? (string) $request->input('sign')
            : '';

        $receipts = PropertyScope::receipts(Receipt::query())
            ->when($propertyId, function ($query) use ($propertyId) {
                $query->where(function ($inner) use ($propertyId) {
                    $inner->whereHas('payment.unit', fn ($unit) => $unit->where('property_id', $propertyId))
                        ->orWhereHas('deposit.unit', fn ($unit) => $unit->where('property_id', $propertyId));
                });
            })
            ->when($tenantId, function ($query) use ($tenantId) {
                $query->where(function ($inner) use ($tenantId) {
                    $inner->whereHas('payment', fn ($payment) => $payment->where('tenant_id', $tenantId))
                        ->orWhereHas('deposit', fn ($deposit) => $deposit->where('tenant_id', $tenantId));
                });
            })
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function ($inner) use ($term, $like) {
                    $inner->where('payer_name', 'like', $like)
                        ->orWhere('property_name', 'like', $like)
                        ->orWhere('unit_label', 'like', $like);
                    if (preg_match('/^\d+$/', $term) === 1) {
                        $inner->orWhere('number', (int) $term);
                    }
                });
            });

        $unsigned = (clone $receipts)->tap(fn ($query) => $this->whereUnsigned($query))->count();
        $signed = (clone $receipts)->tap(fn ($query) => $this->whereSigned($query))->count();

        $filtered = $receipts
            ->when($sign === 'unsigned', fn ($query) => $this->whereUnsigned($query))
            ->when($sign === 'pending', function ($query) {
                $this->whereUnsigned($query);
                $query->whereHas('signLinks', fn ($links) => $links
                    ->whereNull('used_at')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', now()));
            })
            ->when($sign === 'signed', fn ($query) => $this->whereSigned($query));

        $today = Carbon::now('Asia/Dubai');
        $monthStart = $today->copy()->startOfMonth()->toDateString();
        $monthEnd = $today->copy()->endOfMonth()->toDateString();

        $recentMonth = (clone $filtered)
            ->whereDate('issued_on', '>=', $monthStart)
            ->whereDate('issued_on', '<=', $monthEnd)
            ->with(['signLinks' => fn ($query) => $query->latest('id')])
            ->latest('issued_on')
            ->latest('id')
            ->get()
            ->map(fn (Receipt $receipt) => $this->listRow($receipt))
            ->values();

        $page = $filtered
            ->with(['signLinks' => fn ($query) => $query->latest('id')])
            ->latest('issued_on')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Receipts/Index', [
            'filters' => [
                'q' => $term,
                'property' => $propertyId ? (string) $propertyId : '',
                'tenant' => $tenantId ? (string) $tenantId : '',
                'sign' => $sign,
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'tenants' => PropertyScope::tenants(Tenant::query())->orderBy('name')->get(['id', 'name']),
            'counts' => [
                'unsigned' => $unsigned,
                'signed' => $signed,
            ],
            'recent_title' => 'آخر السندات — '.ArabicDate::month((int) $today->month).' '.$today->year,
            'recent_month' => $recentMonth,
            'receipts' => [
                'data' => $page->getCollection()->map(fn (Receipt $receipt) => $this->listRow($receipt))->values(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
                'current' => $page->currentPage(),
                'last' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Receipt $receipt, ReceiptSignLinkService $links): Response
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
                'awaiting_approval' => (bool) $receipt->payment?->awaitsApproval(),
                'notes' => $receipt->notes,
                'signatures' => array_values(array_filter([
                    $receipt->payer_signature_path ? 'payer' : null,
                    $receipt->signature_path ? 'receiver' : null,
                    $receipt->accountant_signature_path ? 'accountant' : null,
                ])),
            ],
            'sign' => $links->staffState($receipt, $this->localHost()),
        ]);
    }

    public function signLink(ReceiptSignLinkRequest $request, Receipt $receipt, ReceiptSignLinkService $links): RedirectResponse
    {
        PropertyScope::authorizeReceipt($receipt);
        $link = $links->issue(
            $receipt,
            $request->user(),
            (string) $request->input('duration'),
            $request->input('until'),
        );
        ActivityLogger::record(
            'created',
            'receipt-sign-link',
            'أُنشئ رابط توقيع لسند '.$receipt->formattedNumber().' حتى '.$link->expires_at->timezone('Asia/Dubai')->format('Y-m-d H:i').'.',
        );

        return redirect()->route('receipts.show', $receipt)->with('success', 'رابط التوقيع جاهز. أرسله للمستأجر قبل انتهاء مدته.');
    }

    public function signHere(ReceiptSignatureRequest $request, Receipt $receipt, ReceiptSignLinkService $links): RedirectResponse
    {
        PropertyScope::authorizeReceipt($receipt);
        $links->signInPerson($receipt, $request->binary());
        ActivityLogger::record(
            'updated',
            'receipt',
            'وُقّع سند '.$receipt->formattedNumber().' من صفحة السند.',
        );

        return redirect()->route('receipts.show', $receipt)->with('success', 'حُفظ التوقيع على السند.');
    }

    public function signForm(string $token, ReceiptSignLinkService $links): Response
    {
        $link = $this->link($token);

        return Inertia::render('Sign/Receipt', $links->publicState($link));
    }

    public function signStore(ReceiptSignatureRequest $request, string $token, ReceiptSignLinkService $links): RedirectResponse
    {
        $link = $this->link($token);
        $links->sign($link, $request->binary());
        $link->loadMissing('receipt');
        ActivityLogger::record(
            'updated',
            'receipt',
            'وقّع المستأجر سند '.$link->receipt->formattedNumber().' من رابط التوقيع.',
        );

        return redirect()->route('receipt-sign.show', ['token' => $token]);
    }

    private function listRow(Receipt $receipt): array
    {
        $link = $receipt->signLinks->first();
        $signed = filled($receipt->payer_signature_path);

        return [
            'id' => $receipt->id,
            'number' => $receipt->formattedNumber(),
            'kind_label' => match ($receipt->kind ?: 'collection') {
                'refund' => 'إرجاع تأمين',
                'deposit' => 'تأمين',
                'exchange' => 'صرف شيك',
                default => 'قبض',
            },
            'payer_name' => $receipt->payer_name,
            'property_name' => $receipt->property_name,
            'unit_label' => $receipt->unit_label,
            'amount' => (string) $receipt->amount,
            'issued_on' => $receipt->issued_on->toDateString(),
            'method_label' => $receipt->method_label,
            'sign_status' => $signed ? 'signed' : ($link?->isOpen() ? 'pending' : 'missing'),
            'sign_label' => $signed ? 'موقّع' : ($link?->isOpen() ? 'بانتظار التوقيع' : 'غير موقّع'),
        ];
    }

    private function whereUnsigned($query): void
    {
        $query->where(function ($inner) {
            $inner->whereNull('payer_signature_path')->orWhere('payer_signature_path', '');
        });
    }

    private function whereSigned($query): void
    {
        $query->whereNotNull('payer_signature_path')->where('payer_signature_path', '!=', '');
    }

    private function link(string $token): ReceiptSignLink
    {
        $link = ReceiptSignLink::query()->where('token', $token)->first();
        abort_unless($link, 404);

        return $link;
    }

    private function localHost(): bool
    {
        return in_array(request()->getHost(), ['localhost', '127.0.0.1', '[::1]'], true);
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
