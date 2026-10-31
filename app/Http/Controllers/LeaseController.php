<?php

namespace App\Http\Controllers;

use App\Enums\CheckStatus;
use App\Enums\LeaseStatus;
use App\Enums\TenantKind;
use App\Http\Requests\LeaseRequest;
use App\Models\Check;
use App\Models\Deposit;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\RentCharge;
use App\Models\Tenant;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\PaymentService;
use App\Services\RentScheduleService;
use App\Support\ChargeRows;
use App\Support\MoneyAmount;
use App\Support\Nationalities;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaseController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim($request->string('q')->toString());
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);

        $leases = PropertyScope::leases(Lease::query())
            ->with(['tenant', 'unit.property'])
            ->when($propertyId, function ($query) use ($propertyId) {
                $query->whereHas('unit', fn ($unit) => $unit->where('property_id', $propertyId));
            })
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function ($inner) use ($like) {
                    $inner->whereHas('tenant', fn ($tenant) => $tenant->where('name', 'like', $like))
                        ->orWhereHas('unit', fn ($unit) => $unit->where('label', 'like', $like));
                });
            })
            ->latest('start_date')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Leases/Index', [
            'filters' => [
                'q' => $term,
                'property' => $propertyId ? (string) $propertyId : '',
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'leases' => [
                'data' => $leases->getCollection()->map(fn (Lease $lease) => [
                    ...$this->card($lease),
                    'remaining' => $lease->inForce() ? '0.00' : $lease->outstandingAmount(),
                ])->values(),
                'prev' => $leases->previousPageUrl(),
                'next' => $leases->nextPageUrl(),
                'current' => $leases->currentPage(),
                'last' => $leases->lastPage(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Leases/Form', [
            'lease' => null,
            'units' => $this->unitOptions(),
            'tenants' => $this->tenantOptions(),
            'suggested_start' => today()->toDateString(),
            'suggested_end' => today()->addYear()->subDay()->toDateString(),
            'locked' => false,
            'banks' => config('rent.banks'),
            'kinds' => TenantKind::options(),
            'nationalities' => Nationalities::options(),
        ]);
    }

    public function store(LeaseRequest $request, RentScheduleService $schedules, PaymentService $payments): RedirectResponse
    {
        $lease = DB::transaction(function () use ($request, $schedules, $payments) {
            $unit = Unit::query()->lockForUpdate()->findOrFail($request->integer('unit_id'));
            PropertyScope::authorizeUnit($unit);

            if ($unit->leases()->inForce()->exists()) {
                throw ValidationException::withMessages([
                    'unit_id' => 'هذه الوحدة عليها عقد ساري.',
                ]);
            }

            [$annual, $count, $monthly] = $this->moneyParts($request);
            $attributes = $request->safe()->except(['annual_rent', 'payment_count', 'instrument', 'checks', 'tenant_mode', 'tenant', 'tenant_phone']);
            if ($request->input('tenant_mode') === 'new') {
                $tenant = Tenant::query()->create($request->validated('tenant'));
                $attributes['tenant_id'] = $tenant->id;
                ActivityLogger::record('created', 'tenant', 'أُضيف المستأجر '.$tenant->name);
            }

            $lease = Lease::query()->create([
                ...$attributes,
                'annual_rent' => $annual,
                'payment_count' => $count,
                'monthly_rent' => $monthly,
                'status' => LeaseStatus::Active,
            ]);

            $schedules->generate($lease);
            if ($request->input('instrument') === 'checks') {
                $payments->recordContractChecks($lease, $request->input('checks'));
            }

            return $lease;
        });

        ActivityLogger::record('created', 'lease', 'أُضيف '.ActivityLogger::leaseLine($lease));
        if ($request->input('instrument') === 'checks') {
            ActivityLogger::record('created', 'check', 'سُجّلت '.count($request->input('checks')).' شيكات مع '.ActivityLogger::leaseLine($lease));
        }

        $message = $request->input('instrument') === 'checks'
            ? 'تم حفظ العقد وتسجيل الشيكات. لا تدخل في الربح إلا بعد إيداعها أو استلام نقد بدلها.'
            : 'تم حفظ العقد وتوليد الأقساط.';

        return redirect()->route('leases.show', $lease)->with('success', $message);
    }

    public function show(Lease $lease): Response
    {
        PropertyScope::authorizeLease($lease);
        $lease->load(['tenant', 'unit.property', 'charges.allocations.payment.checks']);

        return Inertia::render('Leases/Show', [
            'lease' => [
                ...$this->card($lease),
                'notes' => $lease->notes,
                'contract_number' => $lease->contract_number,
                'has_contract' => filled($lease->contract_path),
                'overdue' => $lease->overdueAmount(),
                'remaining' => $lease->outstandingAmount(),
                'next_due' => $lease->nextDueDate(),
                'has_payments' => $lease->payments()->exists(),
                'can_end' => $this->canEnd($lease),
                'can_take_deposit' => $lease->inForce() && ! Deposit::query()
                    ->where('tenant_id', $lease->tenant_id)
                    ->where('unit_id', $lease->unit_id)
                    ->whereColumn('returned_amount', '<', 'amount')
                    ->exists(),
            ],
            'deposits' => Deposit::query()
                ->where('tenant_id', $lease->tenant_id)
                ->where('unit_id', $lease->unit_id)
                ->latest('id')
                ->get()
                ->map(fn (Deposit $deposit) => $deposit->card())
                ->values(),
            'charges' => ChargeRows::make($lease->charges->sortBy('due_date')->values(), $lease->inForce()),
            'contract_checks' => $this->contractChecks($lease),
        ]);
    }

    public function renew(Lease $lease): Response|RedirectResponse
    {
        PropertyScope::authorizeLease($lease);
        $lease->load(['tenant', 'unit.property']);

        if ($lease->inForce()) {
            return redirect()->route('leases.show', $lease)->with('error', 'العقد ما زال ساريًا.');
        }

        if ($lease->unit->leases()->inForce()->exists()) {
            return redirect()->route('leases.index')->with('error', 'الوحدة عليها عقد ساري، ولا يمكن تجديد هذا العقد فوقه.');
        }

        $start = $lease->end_date->copy()->addDay();

        return Inertia::render('Leases/Form', [
            'lease' => [
                'unit_id' => $lease->unit_id,
                'tenant_id' => $lease->tenant_id,
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addYear()->subDay()->toDateString(),
                'monthly_rent' => (string) $lease->monthly_rent,
                'annual_rent' => (string) ($lease->annual_rent ?: bcmul((string) $lease->monthly_rent, (string) ($lease->payment_count ?: 12), 2)),
                'payment_count' => (int) ($lease->payment_count ?: 12),
                'due_day' => $lease->due_day,
                'contract_number' => '',
                'notes' => $lease->notes,
                'unit_label' => $lease->unit->placeLine(),
                'tenant_name' => $lease->tenant->name,
            ],
            'renewal' => [
                'tenant' => $lease->tenant->name,
                'until' => $lease->end_date->toDateString(),
            ],
            'units' => $this->unitOptions(),
            'tenants' => $this->tenantOptions(),
            'suggested_start' => $start->toDateString(),
            'suggested_end' => $start->copy()->addYear()->subDay()->toDateString(),
            'locked' => false,
            'banks' => config('rent.banks'),
            'kinds' => TenantKind::options(),
            'nationalities' => Nationalities::options(),
        ]);
    }

    public function edit(Lease $lease): Response
    {
        PropertyScope::authorizeLease($lease);
        $locked = $lease->payments()->exists();

        return Inertia::render('Leases/Form', [
            'lease' => [
                'id' => $lease->id,
                'unit_id' => $lease->unit_id,
                'tenant_id' => $lease->tenant_id,
                'start_date' => $lease->start_date->toDateString(),
                'end_date' => $lease->end_date->toDateString(),
                'monthly_rent' => (string) $lease->monthly_rent,
                'annual_rent' => (string) ($lease->annual_rent ?: bcmul((string) $lease->monthly_rent, (string) ($lease->payment_count ?: 12), 2)),
                'payment_count' => (int) ($lease->payment_count ?: 12),
                'due_day' => $lease->due_day,
                'contract_number' => $lease->contract_number,
                'notes' => $lease->notes,
                'unit_label' => $lease->unit->placeLine(),
                'tenant_name' => $lease->tenant->name,
                'tenant_phone' => $lease->tenant->phone,
            ],
            'units' => $this->unitOptions($lease),
            'tenants' => $this->tenantOptions(),
            'suggested_start' => $lease->start_date->toDateString(),
            'suggested_end' => $lease->end_date->toDateString(),
            'locked' => $locked,
            'banks' => config('rent.banks'),
        ]);
    }

    public function update(LeaseRequest $request, Lease $lease, RentScheduleService $schedules, PaymentService $payments): RedirectResponse
    {
        PropertyScope::authorizeLease($lease);
        if ($lease->status === LeaseStatus::Ended) {
            return back()->with('error', 'لا يمكن تعديل عقد منتهي.');
        }

        $locked = $lease->payments()->exists();

        if ($locked) {
            $lease->update([
                'notes' => $request->validated('notes'),
                'contract_number' => $request->validated('contract_number'),
            ]);
            $this->saveTenantPhone($request, $lease);
            ActivityLogger::record('updated', 'lease', 'عُدّل '.ActivityLogger::leaseLine($lease));

            return redirect()->route('leases.show', $lease)->with('success', 'تم حفظ رقم العقد والهاتف والملاحظات. الأقساط المقبوضة لا تُعاد جدولتها.');
        }

        DB::transaction(function () use ($request, $lease, $schedules, $payments) {
            $unit = Unit::query()->lockForUpdate()->findOrFail($request->integer('unit_id'));
            PropertyScope::authorizeUnit($unit);
            $busy = $unit->leases()
                ->inForce()
                ->whereKeyNot($lease->id)
                ->exists();

            if ($busy) {
                throw ValidationException::withMessages([
                    'unit_id' => 'هذه الوحدة عليها عقد ساري.',
                ]);
            }

            [$annual, $count, $monthly] = $this->moneyParts($request);
            $scheduleChanged = $lease->start_date->toDateString() !== $request->string('start_date')->toString()
                || $lease->end_date->toDateString() !== $request->string('end_date')->toString()
                || (int) $lease->due_day !== $request->integer('due_day')
                || (int) $lease->payment_count !== $count
                || bccomp((string) $lease->annual_rent, $annual, 2) !== 0;

            $lease->update([
                ...$request->safe()->except(['annual_rent', 'payment_count', 'instrument', 'checks', 'tenant_mode', 'tenant', 'tenant_phone']),
                'annual_rent' => $annual,
                'payment_count' => $count,
                'monthly_rent' => $monthly,
            ]);

            if ($scheduleChanged) {
                $schedules->generate($lease->fresh());
            }

            if ($request->input('instrument') === 'checks') {
                $payments->recordContractChecks($lease->fresh(), $request->input('checks'));
            }

            $this->saveTenantPhone($request, $lease->fresh());
        });

        ActivityLogger::record('updated', 'lease', 'عُدّل '.ActivityLogger::leaseLine($lease));
        if ($request->input('instrument') === 'checks') {
            ActivityLogger::record('created', 'check', 'سُجّلت '.count($request->input('checks')).' شيكات مع '.ActivityLogger::leaseLine($lease));
        }

        $message = $request->input('instrument') === 'checks'
            ? 'تم تحديث العقد وتسجيل الشيكات. لا تدخل في الربح إلا بعد إيداعها أو استلام نقد بدلها.'
            : 'تم تحديث العقد والأقساط.';

        return redirect()->route('leases.show', $lease)->with('success', $message);
    }

    public function end(Request $request, Lease $lease): RedirectResponse
    {
        PropertyScope::authorizeLease($lease);
        if ($lease->status === LeaseStatus::Ended) {
            return back()->with('error', 'العقد منتهي بالفعل.');
        }

        if (bccomp($lease->overdueAmount(), '0.01', 2) >= 0) {
            return redirect()->route('collections.create', [
                'lease' => $lease->id,
                'closing' => 1,
                'return' => '/leases/'.$lease->id,
            ])->with('error', 'لا يُغلق العقد قبل تحصيل المتأخر.');
        }

        $request->validate([
            'clearance' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
        ], [], [
            'clearance' => 'براءة الذمة',
        ]);

        $previous = $lease->clearance_path;
        $path = $lease->clearance_path;
        if ($request->hasFile('clearance')) {
            $path = $request->file('clearance')->store('clearances', 'local');
        }

        DB::transaction(function () use ($lease, $path) {
            $lease->update([
                'status' => LeaseStatus::Ended,
                'clearance_path' => $path,
            ]);

            $lease->charges()
                ->where('waived', false)
                ->whereColumn('paid_amount', '<', 'amount')
                ->update([
                    'waived' => true,
                    'deferred' => false,
                    'deferred_amount' => 0,
                ]);
        });

        if ($request->hasFile('clearance') && filled($previous)) {
            Storage::disk('local')->delete($previous);
        }

        $message = $request->hasFile('clearance')
            ? 'تم إغلاق العقد وأُرفقت براءة الذمة. الأقساط غير المحصّلة أُسقطت ولا تدخل في الربح.'
            : 'تم إغلاق العقد. الأقساط غير المحصّلة أُسقطت ولا تدخل في الربح.';

        ActivityLogger::record('closed', 'lease', 'أُغلق '.ActivityLogger::leaseLine($lease));

        return back()->with('success', $message);
    }

    public function reopen(Lease $lease): RedirectResponse
    {
        PropertyScope::authorizeLease($lease);
        if ($lease->status !== LeaseStatus::Ended) {
            return back()->with('error', 'العقد ساري، ولا يحتاج تراجعًا.');
        }

        $busy = Lease::query()
            ->where('unit_id', $lease->unit_id)
            ->where('status', LeaseStatus::Active)
            ->whereKeyNot($lease->id)
            ->exists();

        if ($busy) {
            return back()->with('error', 'لا يمكن التراجع لأن الوحدة عليها عقد ساري.');
        }

        if (filled($lease->clearance_path)) {
            Storage::disk('local')->delete($lease->clearance_path);
        }

        DB::transaction(function () use ($lease) {
            $lease->update([
                'status' => LeaseStatus::Active,
                'clearance_path' => null,
            ]);

            $lease->charges()->where('waived', true)->update(['waived' => false]);
        });

        ActivityLogger::record('reopened', 'lease', 'تراجع عن إغلاق '.ActivityLogger::leaseLine($lease));

        return back()->with('success', 'تم التراجع عن إغلاق العقد، وعادت الأقساط غير المحصّلة.');
    }

    public function defer(Request $request, RentCharge $charge): RedirectResponse
    {
        $charge->loadMissing('lease.unit');
        PropertyScope::authorizeProperty($charge->lease->unit?->property_id);

        if (! $charge->lease->inForce()) {
            return back()->with('error', 'لا يمكن تأجيل دفعة على عقد منتهي.');
        }

        if ($charge->status->value === 'paid') {
            return back()->with('error', 'لا يمكن تأجيل دفعة مسددة.');
        }

        $remaining = $charge->remaining();
        $mode = $request->string('mode')->toString() === 'partial' ? 'partial' : 'full';
        $raw = trim(MoneyAmount::normalize($request->input('amount')));

        if ($mode === 'partial' && ! preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
            return back()->with('error', 'اكتب مبلغ التأجيل رقمًا ضمن المتبقي من الدفعة.');
        }

        $amount = $mode === 'partial' ? bcadd($raw, '0', 2) : $remaining;

        if ($mode === 'partial' && (bccomp($amount, '0.01', 2) < 0 || bccomp($amount, $remaining, 2) === 1)) {
            return back()->with('error', 'مبلغ التأجيل يجب أن يكون ضمن المتبقي من الدفعة، ولا يزيد عليه.');
        }

        $charge->update([
            'deferred' => true,
            'deferred_amount' => $amount,
        ]);

        $message = bccomp($amount, $remaining, 2) === -1
            ? 'تم تأجيل '.$amount.' درهم من الدفعة. يبقى المبلغ مطلوبًا.'
            : 'تم تأجيل الدفعة كاملة. تبقى مطلوبة، ويُطالب بها مع الدفعة التالية.';

        $charge->loadMissing('lease.tenant', 'lease.unit');
        ActivityLogger::record(
            'deferred',
            'lease',
            'أُجّل '.ActivityLogger::money($amount).' درهم من دفعة '.$charge->lease->tenant->name.' — '.$charge->lease->unit->label,
        );

        return back()->with('success', $message);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function contractChecks(Lease $lease): array
    {
        return Payment::query()
            ->where('lease_id', $lease->id)
            ->with('checks.settlements')
            ->get()
            ->flatMap(fn (Payment $payment) => $payment->checks)
            ->sortBy(fn (Check $check) => $check->due_on->toDateString())
            ->map(fn (Check $check) => [
                'id' => $check->id,
                'number' => $check->number,
                'bank' => $check->bank,
                'amount' => $check->faceAmount(),
                'paid' => $check->settledAmount(),
                'remaining' => $check->remainingAmount(),
                'due_on' => $check->due_on->toDateString(),
                'status' => $check->status->value,
                'status_label' => $check->status->label(),
                'ready' => $check->status === CheckStatus::Partial || $check->due_on->lte(today()),
            ])->values()->all();
    }

    private function saveTenantPhone(LeaseRequest $request, Lease $lease): void
    {
        if (! $request->exists('tenant_phone')) {
            return;
        }

        $phone = trim((string) $request->validated('tenant_phone'));
        $tenant = $lease->tenant()->first();
        if ($tenant === null || $tenant->phone === $phone) {
            return;
        }

        $tenant->update(['phone' => $phone]);
    }

    /**
     * @return array{0: string, 1: int, 2: string}
     */
    private function moneyParts(LeaseRequest $request): array
    {
        $count = max(1, min(12, $request->integer('payment_count')));
        $annual = bcadd((string) $request->input('annual_rent'), '0', 2);

        return [$annual, $count, bcdiv($annual, (string) $count, 2)];
    }

    private function canEnd(Lease $lease): bool
    {
        return $lease->status === LeaseStatus::Active;
    }

    private function card(Lease $lease): array
    {
        return [
            'id' => $lease->id,
            'tenant' => $lease->tenant->name,
            'tenant_id' => $lease->tenant_id,
            'unit' => $lease->unit->label,
            'place' => $lease->unit->placeLine(),
            'unit_id' => $lease->unit_id,
            'property' => $lease->unit->property->name,
            'start_date' => $lease->start_date->toDateString(),
            'end_date' => $lease->end_date->toDateString(),
            'monthly_rent' => (string) $lease->monthly_rent,
            'annual_rent' => (string) ($lease->annual_rent ?: bcmul((string) $lease->monthly_rent, '12', 2)),
            'payment_count' => (int) ($lease->payment_count ?: 12),
            'has_clearance' => filled($lease->clearance_path),
            'due_day' => $lease->due_day,
            'status_label' => $lease->statusLabel(),
            'active' => $lease->inForce(),
            'closed' => $lease->status === LeaseStatus::Ended,
        ];
    }

    private function tenantOptions()
    {
        $ids = PropertyScope::ids();
        $query = Tenant::query()->orderBy('name');

        if ($ids === null) {
            return $query->get(['id', 'name', 'phone']);
        }

        $list = $ids === [] ? [0] : $ids;

        return $query->where(function ($inner) use ($list) {
            $inner->whereDoesntHave('leases')
                ->orWhereHas('leases.unit', fn ($unit) => $unit->whereIn('property_id', $list));
        })->get(['id', 'name', 'phone']);
    }

    private function unitOptions(?Lease $current = null)
    {
        return PropertyScope::units(Unit::query())
            ->with([
                'property',
                'leases' => fn ($query) => $query->inForce(),
            ])
            ->orderBy('label')
            ->get()
            ->filter(function (Unit $unit) use ($current) {
                $active = $unit->leases->first();

                return $active === null || $active->id === $current?->id;
            })
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'label' => $unit->placeLine(),
            ])
            ->values();
    }
}
