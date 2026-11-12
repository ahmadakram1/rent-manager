<?php

namespace App\Http\Controllers;

use App\Models\Lease;
use App\Models\Property;
use App\Models\RentCharge;
use App\Models\Unit;
use App\Support\ChargeRows;
use App\Support\LeaseBalances;
use App\Support\PrintDocument;
use App\Support\PropertyScope;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatementController extends Controller
{
    public function index(Request $request): Response
    {
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);

        $units = PropertyScope::units(Unit::query())
            ->with(['property', 'leases' => fn ($query) => $query->with('tenant')->orderByDesc('start_date')])
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->orderBy('property_id')
            ->orderBy('label')
            ->get();
        $balances = LeaseBalances::for($units->flatMap(fn (Unit $unit) => $unit->leases->pluck('id')));

        return Inertia::render('Statements/Index', [
            'filters' => [
                'property' => $propertyId ? (string) $propertyId : '',
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => $units->map(function (Unit $unit) use ($balances) {
                $lease = $unit->leases->first(fn (Lease $item) => $item->status->value === 'active')
                    ?? $unit->leases->first(function (Lease $item) use ($balances) {
                        $remaining = $balances[$item->id]['remaining'] ?? '0.00';

                        return bccomp($remaining, '0.01', 2) >= 0;
                    })
                    ?? $unit->leases->first();
                $money = $lease ? ($balances[$lease->id] ?? null) : null;

                return [
                    'id' => $unit->id,
                    'label' => $unit->label,
                    'property' => $unit->property->name,
                    'kind_label' => $unit->kind->label(),
                    'tenant' => $lease?->tenant?->name,
                    'overdue' => $money['overdue'] ?? '0.00',
                    'remaining' => $money['remaining'] ?? '0.00',
                    'next_due' => $money['next_due'] ?? null,
                    'has_lease' => $lease !== null,
                ];
            })->values(),
        ]);
    }

    public function show(Unit $unit): Response
    {
        PropertyScope::authorizeUnit($unit);
        $unit->load('property');
        $leaseId = request()->integer('lease');

        $leases = $unit->leases()->with('tenant')->orderByDesc('start_date')->get();
        $lease = $leaseId
            ? $leases->firstWhere('id', $leaseId)
            : ($leases->first(fn (Lease $item) => $item->status->value === 'active') ?? $leases->first());

        $summary = null;
        $charges = [];

        if ($lease instanceof Lease) {
            $lease->load(['charges.allocations.payment.checks', 'tenant']);
            $summary = [
                'id' => $lease->id,
                'tenant' => $lease->tenant->name,
                'status_label' => $lease->statusLabel(),
                'active' => $lease->inForce(),
                'overdue' => $lease->overdueAmount(),
                'remaining' => $lease->outstandingAmount(),
                'next_due' => $lease->nextDueDate(),
                'monthly_rent' => (string) $lease->monthly_rent,
                'annual_rent' => (string) ($lease->annual_rent ?: bcmul((string) $lease->monthly_rent, (string) ($lease->payment_count ?: 12), 2)),
            ];
            $charges = ChargeRows::make(
                $lease->charges->sortBy('due_date')->values(),
                $lease->inForce(),
            );
        }

        return Inertia::render('Statements/Show', [
            'unit' => [
                'id' => $unit->id,
                'label' => $unit->label,
                'property' => $unit->property->name,
                'kind_label' => $unit->kind->label(),
                'place' => $unit->placeLine(),
            ],
            'leases' => $leases->map(fn (Lease $item) => [
                'id' => $item->id,
                'label' => $item->tenant->name.' — '.$item->status->label(),
            ])->values(),
            'summary' => $summary,
            'charges' => $charges,
        ]);
    }

    public function print(Unit $unit): View
    {
        PropertyScope::authorizeUnit($unit);
        [$unit, $lease, $charges] = $this->sheet($unit);

        $contractValue = (string) ($lease->annual_rent ?: bcmul((string) $lease->monthly_rent, (string) ($lease->payment_count ?: 12), 2));
        $fields = [
            PrintDocument::field('Tenant', 'المستأجر', $lease->tenant->name),
            PrintDocument::field('Contract value', 'قيمة العقد', PrintDocument::money($contractValue)),
            PrintDocument::field('Outstanding', 'المتبقي', PrintDocument::money($lease->outstandingAmount())),
            PrintDocument::field('Overdue', 'المتأخر', PrintDocument::money($lease->overdueAmount())),
        ];
        foreach ($charges as $charge) {
            $line = $charge['period'].' — مستحق '.$charge['due_date'].' — '.$charge['amount'].' — مدفوع '.$charge['paid_amount'].' — متبقي '.$charge['remaining'].' — '.$charge['label'];
            if ($charge['paid_before_due']) {
                $line .= ' — لم يحين موعدها بعد';
            }
            $fields[] = PrintDocument::field('Charge', 'القسط', $line);
        }

        return view('prints.sheet', [
            'title_ar' => 'كشف حساب',
            'title_en' => 'Account statement',
            'property' => $unit->placeLine(),
            'fields' => $fields,
        ]);
    }

    public function printCharge(Unit $unit, RentCharge $charge): View
    {
        PropertyScope::authorizeUnit($unit);
        $unit->load('property');
        $charge->load('lease');
        abort_unless($charge->lease->unit_id === $unit->id, 404);
        $rows = ChargeRows::make(collect([$charge->load('allocations')]), false);
        $row = $rows[0];

        $fields = [
            PrintDocument::field('Period', 'الفترة', $row['period']),
            PrintDocument::field('Due date', 'الاستحقاق', $row['due_date']),
            PrintDocument::field('Amount', 'المبلغ', PrintDocument::money($row['amount'])),
            PrintDocument::field('Paid', 'المدفوع', PrintDocument::money($row['paid_amount'])),
            PrintDocument::field('Remaining', 'المتبقي', PrintDocument::money($row['remaining'])),
            PrintDocument::field('Status', 'الحالة', $row['label']),
        ];
        if ($row['paid_before_due']) {
            $fields[] = PrintDocument::field('Note', 'ملاحظة', 'لم يحين موعدها بعد');
        }

        return view('prints.sheet', [
            'title_ar' => 'دفعة من كشف الحساب',
            'title_en' => 'Statement charge',
            'property' => $unit->placeLine(),
            'fields' => $fields,
        ]);
    }

    /**
     * @return array{0: Unit, 1: Lease, 2: array<int, array<string, mixed>>}
     */
    private function sheet(Unit $unit): array
    {
        $unit->load('property');
        $lease = $unit->leases()->with(['tenant', 'charges'])->findOrFail(request()->integer('lease') ?: $unit->leases()->where('status', 'active')->value('id'));
        $charges = ChargeRows::make($lease->charges->sortBy('due_date')->values(), false);

        return [$unit, $lease, $charges];
    }
}
