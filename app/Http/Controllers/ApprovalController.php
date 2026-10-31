<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\PaymentService;
use App\Support\PropertyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim($request->string('q')->toString());
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);
        $unitId = $request->integer('unit') ?: null;
        $withdrawnOnly = $request->boolean('withdrawn');
        $focus = $request->integer('focus') ?: null;
        [$from, $to] = $this->period($request);
        $status = in_array($request->input('status'), ['waiting', 'approved', 'all'], true)
            ? (string) $request->input('status')
            : 'waiting';
        if ($withdrawnOnly) {
            $status = 'waiting';
        }

        if ($unitId) {
            $unitOk = PropertyScope::units(Unit::query()->whereKey($unitId))
                ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
                ->exists();
            if (! $unitOk) {
                $unitId = null;
            }
        }

        $cash = Payment::query()
            ->where('method', PaymentMethod::Cash)
            ->when($propertyId, fn ($query) => $query->whereHas('unit', fn ($unit) => $unit->where('property_id', $propertyId)))
            ->when($unitId, fn ($query) => $query->where('unit_id', $unitId))
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->whereHas('tenant', fn ($tenant) => $tenant->where('name', 'like', $like));
            });

        $waitingCount = (clone $cash)->whereNull('approved_at')->count();
        $waitingAmount = bcadd((string) (clone $cash)->whereNull('approved_at')->sum('amount'), '0', 2);
        $approvedCount = (clone $cash)->tap(fn (Builder $query) => $this->approvedInPeriod($query, $from, $to))->count();
        $approvedAmount = bcadd((string) (clone $cash)->tap(fn (Builder $query) => $this->approvedInPeriod($query, $from, $to))->sum('amount'), '0', 2);

        $page = $cash
            ->when($withdrawnOnly, fn ($query) => $query->whereNotNull('withdrawn_at'))
            ->when($status === 'waiting', fn ($query) => $query->whereNull('approved_at'))
            ->when($status === 'approved', fn ($query) => $this->approvedInPeriod($query, $from, $to))
            ->when($status === 'all', function ($query) use ($from, $to) {
                $query->where(function ($inner) use ($from, $to) {
                    $inner->whereNull('approved_at')
                        ->orWhere(fn ($approved) => $this->approvedInPeriod($approved, $from, $to));
                });
            })
            ->with(['tenant', 'unit.property', 'receipt', 'user'])
            ->orderByRaw('case when approved_at is null and withdrawn_at is not null then 0 when approved_at is null then 1 else 2 end')
            ->latest('paid_on')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Approvals/Index', [
            'filters' => [
                'q' => $term,
                'property' => $propertyId ? (string) $propertyId : '',
                'unit' => $unitId ? (string) $unitId : '',
                'status' => $status,
                'from' => $from,
                'to' => $to,
                'withdrawn' => $withdrawnOnly ? '1' : '',
                'focus' => $focus ? (string) $focus : '',
            ],
            'summary' => [
                'waiting_count' => $waitingCount,
                'waiting_amount' => $waitingAmount,
                'approved_count' => $approvedCount,
                'approved_amount' => $approvedAmount,
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => PropertyScope::units(Unit::query())
                ->with('property')
                ->orderBy('label')
                ->get()
                ->map(fn (Unit $unit) => [
                    'id' => $unit->id,
                    'property_id' => $unit->property_id,
                    'label' => $unit->kindNumber(),
                ])
                ->values(),
            'approvals' => [
                'data' => $page->getCollection()->map(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'tenant' => $payment->tenant->name,
                    'property' => $payment->unit->property->name,
                    'unit' => $payment->unit->kindNumber(),
                    'paid_on' => $payment->paid_on->toDateString(),
                    'amount' => (string) $payment->amount,
                    'receipt_id' => $payment->receipt?->id,
                    'receipt_number' => $payment->receipt?->formattedNumber(),
                    'collector' => $payment->user?->name,
                    'status' => $payment->approved_at === null ? 'waiting' : 'approved',
                    'status_label' => $payment->approved_at === null ? 'قيد الإنتظار' : 'معتمد',
                    'withdrawn' => $payment->approved_at === null && $payment->withdrawn_at !== null,
                ])->values(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
                'current' => $page->currentPage(),
                'last' => $page->lastPage(),
            ],
        ]);
    }

    public function approve(Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->guardCash($payment);
        $payments->approve($payment);
        $payment->loadMissing('tenant');
        ActivityLogger::record(
            'approved',
            'collection',
            'اعتُمد تحصيل '.ActivityLogger::money($payment->amount).' درهم من '.$payment->tenant->name.' ودخل الحساب.',
        );

        return back()->with('success', 'اعتُمد التحصيل ودخل في الحساب.');
    }

    public function withdraw(Payment $payment, PaymentService $payments): RedirectResponse
    {
        $this->guardCash($payment);
        $payments->withdrawApproval($payment);
        $payment->loadMissing('tenant');
        ActivityLogger::record(
            'withdrawn',
            'collection',
            'تراجع عن اعتماد تحصيل '.ActivityLogger::money($payment->amount).' درهم من '.$payment->tenant->name.' وخرج من الحساب.',
        );

        return back()->with('success', 'تُراجع عن الاعتماد وخرج المبلغ من الحساب.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function period(Request $request): array
    {
        $today = today();
        $from = $request->input('from');
        $to = $request->input('to');
        $from = is_string($from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            ? $from
            : $today->copy()->startOfMonth()->toDateString();
        $to = is_string($to) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)
            ? $to
            : $today->toDateString();

        if ($from > $to) {
            return [$to, $from];
        }

        return [$from, $to];
    }

    private function approvedInPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query->whereNotNull('approved_at')
            ->whereDate('approved_at', '>=', $from)
            ->whereDate('approved_at', '<=', $to);
    }

    private function guardCash(Payment $payment): void
    {
        if ($payment->method !== PaymentMethod::Cash) {
            abort(404);
        }
    }
}
