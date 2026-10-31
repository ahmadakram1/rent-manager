<?php

namespace App\Http\Controllers;

use App\Enums\CheckStatus;
use App\Enums\LeaseStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\CheckExchangeRequest;
use App\Http\Requests\CheckSettleRequest;
use App\Http\Requests\CollectionRequest;
use App\Models\Check;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Receipt;
use App\Models\RentCharge;
use App\Models\Tenant;
use App\Services\ActivityLogger;
use App\Services\PaymentService;
use App\Services\ReceiptSignLinkService;
use App\Support\ArabicDate;
use App\Support\PayerSignMode;
use App\Support\LeaseBalances;
use App\Support\PropertyScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CollectionController extends Controller
{
    public function index(Request $request): Response
    {
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);

        $tenantId = $request->integer('tenant') ?: null;
        if ($tenantId && ! PropertyScope::tenants(Tenant::query()->whereKey($tenantId))->exists()) {
            $tenantId = null;
        }

        $today = today();
        $currentYear = (int) $today->year;
        $currentMonth = (int) $today->month;
        $years = $this->years($currentYear);
        $year = $request->integer('year') ?: $currentYear;
        if (! in_array($year, $years, true)) {
            $year = $currentYear;
        }
        $month = $request->integer('month') ?: $currentMonth;
        if ($month < 1 || $month > 12) {
            $month = $currentMonth;
        }

        $start = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Dubai');
        $end = $start->copy()->endOfMonth();
        $todayText = $today->toDateString();
        $dueMonth = $this->visibleCharges($propertyId, $tenantId)
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $overdue = $this->visibleCharges($propertyId, $tenantId)
            ->where('due_date', '<', $todayText)
            ->whereYear('due_date', $year)
            ->where(function (Builder $query) use ($start, $end) {
                $query->where('due_date', '<', $start->toDateString())
                    ->orWhere('due_date', '>', $end->toDateString());
            })
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $checks = PropertyScope::checks(Check::query()
            ->with(['payment.tenant', 'payment.unit.property', 'settlements'])
            ->whereIn('status', [CheckStatus::Pending, CheckStatus::Returned, CheckStatus::Partial])
            ->when($propertyId, fn (Builder $query) => $query->whereHas('payment.unit', fn (Builder $unit) => $unit->where('property_id', $propertyId)))
            ->when($tenantId, fn (Builder $query) => $query->whereHas('payment', fn (Builder $payment) => $payment->where('tenant_id', $tenantId)))
            ->orderBy('due_on'))
            ->get();

        $receipts = PropertyScope::receipts(Receipt::query()
            ->when($propertyId, function (Builder $query) use ($propertyId) {
                $query->where(function (Builder $inner) use ($propertyId) {
                    $inner->whereHas('payment.unit', fn (Builder $unit) => $unit->where('property_id', $propertyId))
                        ->orWhereHas('deposit.unit', fn (Builder $unit) => $unit->where('property_id', $propertyId));
                });
            })
            ->when($tenantId, function (Builder $query) use ($tenantId) {
                $query->where(function (Builder $inner) use ($tenantId) {
                    $inner->whereHas('payment', fn (Builder $payment) => $payment->where('tenant_id', $tenantId))
                        ->orWhereHas('deposit', fn (Builder $deposit) => $deposit->where('tenant_id', $tenantId));
                });
            })
            ->latest('id')
            ->limit(8))
            ->get();

        return Inertia::render('Collections/Index', [
            'filters' => [
                'property' => $propertyId ? (string) $propertyId : '',
                'tenant' => $tenantId ? (string) $tenantId : '',
                'year' => (string) $year,
                'month' => (string) $month,
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'tenants' => PropertyScope::tenants(Tenant::query())->orderBy('name')->get(['id', 'name']),
            'years' => array_map('strval', $years),
            'months' => collect(range(1, 12))->map(fn (int $value) => [
                'value' => (string) $value,
                'label' => ArabicDate::month($value),
            ])->all(),
            'due_title' => $year === $currentYear && $month === $currentMonth
                ? 'استحقاق هذا الشهر'
                : 'استحقاق '.ArabicDate::month($month).' '.$year,
            'due_month' => $dueMonth->map(fn (RentCharge $charge) => $this->chargeRow($charge, $todayText))->values(),
            'overdue' => $overdue->map(fn (RentCharge $charge) => $this->chargeRow($charge, $todayText))->values(),
            'checks' => $checks->map(fn (Check $check) => [
                'id' => $check->id,
                'number' => $check->number,
                'bank' => $check->bank,
                'due_on' => $check->due_on->toDateString(),
                'amount' => $check->faceAmount(),
                'paid' => $check->settledAmount(),
                'remaining' => $check->remainingAmount(),
                'tenant' => $check->payment->tenant->name,
                'unit' => $check->payment->unit->placeLine(),
                'ready' => $check->due_on->lte(today()),
                'status' => $check->status->value,
                'status_label' => $check->status->label(),
            ])->values(),
            'receipts' => $receipts->map(fn (Receipt $receipt) => [
                'id' => $receipt->id,
                'number' => $receipt->formattedNumber(),
                'payer_name' => $receipt->payer_name,
                'amount' => (string) $receipt->amount,
                'issued_on' => $receipt->issued_on->toDateString(),
                'method_label' => $receipt->method_label,
            ])->values(),
        ]);
    }

    public function create(): Response
    {
        $selected = request()->integer('lease') ?: null;
        if ($selected && ! PropertyScope::leases(Lease::query()->whereKey($selected))->exists()) {
            $selected = null;
        }
        $closing = request()->boolean('closing');
        $finish = request()->boolean('finish');
        $suggested = $this->suggestedAmount($selected, request()->integer('charge'));
        $nextMonth = null;
        if ($finish && $selected) {
            $finishLease = Lease::query()->find($selected);
            if ($finishLease) {
                $suggested = $finishLease->outstandingAmount();
            }
        }
        if ($closing && $selected) {
            $closingLease = Lease::query()->find($selected);
            if ($closingLease) {
                $overdue = $closingLease->overdueAmount();
                if (bccomp($overdue, '0.01', 2) >= 0) {
                    $suggested = $overdue;
                }
                $upcoming = $closingLease->charges()
                    ->where('waived', false)
                    ->whereColumn('paid_amount', '<', 'amount')
                    ->whereDate('due_date', '>=', today()->toDateString())
                    ->orderBy('due_date')
                    ->first();
                $nextMonth = $upcoming?->remaining();
            }
        }

        $leases = PropertyScope::leases(Lease::query()
            ->with(['tenant', 'unit.property'])
            ->whereHas('charges', fn ($charges) => $charges->where('waived', false)->whereColumn('paid_amount', '<', 'amount'))
            ->orderBy('id'))
            ->get();
        $balances = LeaseBalances::for($leases->pluck('id'));
        $leases = $leases->map(function (Lease $lease) use ($balances) {
            $money = $balances[$lease->id] ?? ['remaining' => '0.00', 'overdue' => '0.00', 'next_due' => null];

            return [
                'id' => $lease->id,
                'label' => $lease->tenant->name.' — '.$lease->unit->placeLine().($lease->inForce() ? '' : ' — منتهي'),
                'outstanding' => $money['remaining'],
                'overdue' => $money['overdue'],
                'next_due' => $money['next_due'],
            ];
        })->values();

        return Inertia::render('Collections/Create', [
            'leases' => $leases,
            'selected' => $selected,
            'suggested' => $suggested,
            'closing' => $closing,
            'finish' => $finish,
            'next_month' => $nextMonth,
            'return_to' => $this->returnPath(request()->string('return')->toString()),
            'methods' => PaymentMethod::options(),
            'banks' => config('rent.banks'),
            'today' => today()->toDateString(),
            'signatures_optional' => (bool) request()->user()?->is_admin,
        ]);
    }

    public function store(CollectionRequest $request, PaymentService $payments, ReceiptSignLinkService $links): RedirectResponse
    {
        $lease = Lease::query()->findOrFail($request->integer('lease_id'));
        PropertyScope::authorizeLease($lease);

        if ($lease->status !== LeaseStatus::Active && bccomp($lease->outstandingAmount(), '0.01', 2) < 0) {
            return back()->with('error', 'لا يوجد مبلغ متبقٍ على هذا العقد.');
        }

        $payment = $payments->collect($lease, [
            'amount' => (string) $request->input('amount'),
            'method' => $request->string('method')->toString(),
            'paid_on' => $request->string('paid_on')->toString(),
            'notes' => $request->input('notes'),
            'checks' => $request->input('checks', []),
            'payer_signature' => $request->string('payer_signature')->toString(),
            'receiver_signature' => $request->string('receiver_signature')->toString(),
            'accountant_signature' => $request->string('accountant_signature')->toString(),
        ]);

        $payment->loadMissing('tenant', 'receipt');
        PayerSignMode::afterIssue($request, $payment->receipt, $request->user(), $links);
        $how = $payment->method === PaymentMethod::Check ? 'شيكًا' : 'نقدًا';
        ActivityLogger::record(
            'collected',
            'collection',
            'تحصيل '.ActivityLogger::money($payment->amount).' درهم '.$how.' من '.$payment->tenant->name,
        );

        if ($payment->awaitsApproval()) {
            $user = $request->user();
            $redirect = $user && ($user->is_admin || $user->allows('receipts'))
                ? redirect()->route('receipts.show', $payment->receipt)
                : redirect()->route('collections.index');

            return $redirect->with('success', PayerSignMode::requested($request)
                ? 'سُجّل التحصيل وهو قيد الإنتظار. أرسل رابط التوقيع للمستأجر، ولا يدخل الحساب قبل اعتماد المشرف.'
                : 'سُجّل التحصيل وهو قيد الإنتظار. لا يدخل الحساب قبل اعتماد المشرف.');
        }

        if ($request->boolean('finish')) {
            $lease->unsetRelation('charges');
            if (bccomp($lease->outstandingAmount(), '0.01', 2) >= 0) {
                return redirect()->route('collections.create', [
                    'lease' => $lease->id,
                    'finish' => 1,
                    'return' => '/leases/'.$lease->id,
                ])->with('success', 'تم التحصيل. بقي مبلغ على العقد، أكمله قبل الإنهاء.')
                    ->with('receipt_url', route('receipts.show', $payment->receipt));
            }

            return redirect('/leases/'.$lease->id.'?close=1')
                ->with('success', 'تم تحصيل المتبقي. يمكنك الآن إنهاء العقد.')
                ->with('receipt_url', route('receipts.show', $payment->receipt));
        }

        if ($request->boolean('closing')) {
            $lease->unsetRelation('charges');
            if (bccomp($lease->overdueAmount(), '0.01', 2) >= 0) {
                return redirect()->route('collections.create', [
                    'lease' => $lease->id,
                    'closing' => 1,
                    'return' => '/leases/'.$lease->id,
                ])->with('success', 'تم التحصيل. بقي متأخر على العقد، أكمل تحصيله قبل الإغلاق.')
                    ->with('receipt_url', route('receipts.show', $payment->receipt));
            }

            return redirect('/leases/'.$lease->id.'?close=1')
                ->with('success', 'تم تحصيل المتأخر. يمكنك الآن إغلاق العقد.')
                ->with('receipt_url', route('receipts.show', $payment->receipt));
        }

        $returnTo = $this->returnPath($request->string('return_to')->toString());
        $redirect = $returnTo
            ? redirect($returnTo)
            : redirect()->route('receipts.show', $payment->receipt);

        return $redirect
            ->with('success', PayerSignMode::requested($request)
                ? 'تم إصدار سند القبض. أرسل رابط التوقيع للمستأجر من صفحة السند.'
                : 'تم إصدار سند القبض.')
            ->with('receipt_url', route('receipts.show', $payment->receipt));
    }

    public function settle(CheckSettleRequest $request, Check $check, PaymentService $payments): RedirectResponse
    {
        PropertyScope::authorizeCheck($check);
        $mode = $request->string('mode')->toString();
        $payments->settleCheck($check, CheckStatus::from($mode));

        $check->loadMissing('payment.tenant');
        $who = $check->payment->tenant->name;
        $amount = ActivityLogger::money($check->amount);
        $number = $check->number;
        [$action, $summary] = match ($mode) {
            'deposited' => ['deposited', 'أُودع الشيك '.$number.' بمبلغ '.$amount.' درهم من '.$who],
            'cashed_instead' => ['cashed', 'استُبدل الشيك '.$number.' بنقد بمبلغ '.$amount.' درهم من '.$who],
            default => ['returned', 'رجع الشيك '.$number.' بمبلغ '.$amount.' درهم من '.$who],
        };
        ActivityLogger::record($action, 'check', $summary);

        $message = match ($mode) {
            'deposited' => 'تم إيداع الشيك في الحساب.',
            'cashed_instead' => 'تم استلام النقد وإعادة الشيك للمستأجر.',
            default => 'رجع الشيك، وعاد مبلغه على الأقساط حتى يُسدد.',
        };

        return back()->with('success', $message);
    }

    public function cash(Check $check): Response|RedirectResponse
    {
        PropertyScope::authorizeCheck($check);
        $check->load(['payment.tenant', 'payment.unit.property', 'settlements']);
        $blocked = ! $check->status->awaitsCash()
            || ($check->status === CheckStatus::Pending && $check->due_on->gt(today()))
            || bccomp($check->remainingAmount(), '0.01', 2) < 0;

        if ($blocked) {
            return redirect()->route('collections.index')->with('error', $check->status === CheckStatus::Pending && $check->due_on->gt(today())
                ? 'لا يُصرف الشيك قبل تاريخ استحقاقه.'
                : 'هذا الشيك لا يُستبدل بنقد الآن.');
        }

        return Inertia::render('Checks/Cash', [
            'check' => [
                'id' => $check->id,
                'number' => $check->number,
                'bank' => $check->bank,
                'amount' => $check->faceAmount(),
                'paid' => $check->settledAmount(),
                'remaining' => $check->remainingAmount(),
                'due_on' => $check->due_on->toDateString(),
                'tenant' => $check->payment->tenant->name,
                'unit' => $check->payment->unit->placeLine(),
            ],
            'today' => today()->toDateString(),
            'signatures_optional' => (bool) request()->user()?->is_admin,
        ]);
    }

    public function cashStore(CheckExchangeRequest $request, Check $check, PaymentService $payments, ReceiptSignLinkService $links): RedirectResponse
    {
        PropertyScope::authorizeCheck($check);
        $receipt = $payments->exchangeCheckForCash($check, [
            'mode' => $request->string('mode')->toString(),
            'amount' => (string) $request->input('amount'),
            'paid_on' => $request->string('paid_on')->toString(),
            'notes' => $request->input('notes'),
            'payer_signature' => $request->input('payer_signature'),
            'receiver_signature' => $request->string('receiver_signature')->toString(),
            'accountant_signature' => $request->input('accountant_signature'),
        ]);

        $check->refresh()->loadMissing('payment.tenant');
        ActivityLogger::record(
            'cashed',
            'check',
            'سند قبض نقد بدل الشيك '.$check->number.' بمبلغ '.ActivityLogger::money((string) $receipt->amount).' من '.$check->payment->tenant->name,
        );

        $message = $check->status === CheckStatus::Partial
            ? 'صدر سند القبض بالمبلغ المسدد. الحالة مسدد جزئي، والباقي يبقى على الشيك حتى يُسدد.'
            : 'صدر سند القبض. استُلم النقد وأُعيد الشيك، والمبلغ لا يُحسب مرة ثانية.';

        PayerSignMode::afterIssue($request, $receipt, $request->user(), $links);

        return redirect()->route('receipts.show', $receipt)
            ->with('success', PayerSignMode::requested($request)
                ? $message.' أرسل رابط التوقيع للمستأجر من صفحة السند.'
                : $message);
    }

    private function returnPath(string $path): ?string
    {
        if (preg_match('#^/(units/\d+/statement|leases/\d+)(\?lease=\d+)?$#', $path) !== 1) {
            return null;
        }

        return $path;
    }

    private function suggestedAmount(?int $leaseId, int $chargeId): ?string
    {
        if (! $leaseId || ! $chargeId) {
            return null;
        }

        $charge = RentCharge::query()->whereKey($chargeId)->where('lease_id', $leaseId)->first();

        if (! $charge || ! PropertyScope::charges(RentCharge::query()->whereKey($charge->id))->exists() || bccomp($charge->remaining(), '0', 2) !== 1) {
            return null;
        }

        return $charge->remaining();
    }

    /**
     * @return Builder<RentCharge>
     */
    private function visibleCharges(?int $propertyId, ?int $tenantId): Builder
    {
        return PropertyScope::charges($this->openCharges()
            ->when($propertyId, fn (Builder $query) => $query->whereHas('lease.unit', fn (Builder $unit) => $unit->where('property_id', $propertyId)))
            ->when($tenantId, fn (Builder $query) => $query->whereHas('lease', fn (Builder $lease) => $lease->where('tenant_id', $tenantId))));
    }

    /**
     * @return array<int, int>
     */
    private function years(int $current): array
    {
        $found = [$current];
        foreach ([
            PropertyScope::charges(RentCharge::query())->min('due_date'),
            PropertyScope::charges(RentCharge::query())->max('due_date'),
        ] as $date) {
            if ($date) {
                $found[] = (int) substr((string) $date, 0, 4);
            }
        }

        $years = array_values(array_unique($found));
        sort($years);

        return $years;
    }

    /**
     * @return Builder<RentCharge>
     */
    private function openCharges(): Builder
    {
        return RentCharge::query()
            ->with(['lease.tenant', 'lease.unit.property'])
            ->where('waived', false)
            ->whereColumn('paid_amount', '<', 'amount');
    }

    private function chargeRow(RentCharge $charge, string $today): array
    {
        $due = $charge->due_date->toDateString();

        return [
            'id' => $charge->id,
            'lease_id' => $charge->lease_id,
            'period' => ArabicDate::period((int) $charge->year, (int) $charge->month),
            'due_date' => $due,
            'due_today' => $due === $today,
            'remaining' => $charge->remaining(),
            'deferred' => $charge->deferred,
            'tenant' => $charge->lease->tenant->name,
            'unit' => $charge->lease->unit->placeLine(),
        ];
    }
}
