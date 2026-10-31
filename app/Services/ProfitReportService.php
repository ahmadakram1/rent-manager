<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Property;
use App\Models\ServiceContract;
use App\Support\PropertyScope;
use Illuminate\Support\Collection;

class ProfitReportService
{
    public function __construct(private IncomeService $income) {}

    /**
     * @return array{rows: array<int, array<string, mixed>>, totals: array{income: string, expenses: string, services: string, net: string}}
     */
    public function build(string $from, string $to): array
    {
        $properties = PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']);
        $propertyIds = $properties->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->income->limitTo($propertyIds);

        $expenseLines = $this->expenseLines($propertyIds, $from, $to);
        $serviceLines = $this->serviceLines($propertyIds, $from, $to);

        $rows = $properties->map(function (Property $property) use ($expenseLines, $serviceLines, $from, $to) {
            $earned = $this->income->between($from, $to, $property->id);
            $spent = $this->income->expensesBetween($from, $to, $property->id);
            $services = $this->income->servicesBetween($from, $to, $property->id);

            return [
                'id' => $property->id,
                'name' => $property->name,
                'income' => $earned,
                'expenses' => $spent,
                'services' => $services,
                'net' => $this->net($earned, $spent, $services),
                'expense_lines' => $expenseLines->get($property->id, collect())->values()->all(),
                'service_lines' => $serviceLines->get($property->id, collect())->values()->all(),
            ];
        })->filter(fn (array $row) => $this->hasMovement($row))->values()->all();

        $totalIncome = $this->income->between($from, $to);
        $totalExpenses = $this->income->expensesBetween($from, $to);
        $totalServices = $this->income->servicesBetween($from, $to);

        return [
            'rows' => $rows,
            'totals' => [
                'income' => $totalIncome,
                'expenses' => $totalExpenses,
                'services' => $totalServices,
                'net' => $this->net($totalIncome, $totalExpenses, $totalServices),
            ],
        ];
    }

    /**
     * @param  array<int, int>  $propertyIds
     * @return Collection<int|string, Collection<int, array{id: int, date: string, title: string, amount: string}>>
     */
    private function expenseLines(array $propertyIds, string $from, string $to): Collection
    {
        if ($propertyIds === []) {
            return collect();
        }

        return Expense::query()
            ->whereIn('property_id', $propertyIds)
            ->where('spent_on', '>=', $from)
            ->where('spent_on', '<=', $to)
            ->orderBy('spent_on')
            ->orderBy('id')
            ->get()
            ->groupBy('property_id')
            ->map(fn (Collection $lines) => $lines->map(fn (Expense $expense) => [
                'id' => $expense->id,
                'date' => $expense->spent_on->toDateString(),
                'title' => filled($expense->title) ? (string) $expense->title : $expense->categoryLabel(),
                'amount' => bcadd((string) $expense->amount, '0', 2),
            ]));
    }

    /**
     * Settled contracts use the same date as IncomeService::servicesBetween:
     * payment_due_on when it is set, otherwise start_date.
     *
     * @param  array<int, int>  $propertyIds
     * @return Collection<int|string, Collection<int, array{id: int, title: string, amount: string}>>
     */
    private function serviceLines(array $propertyIds, string $from, string $to): Collection
    {
        if ($propertyIds === []) {
            return collect();
        }

        return ServiceContract::query()
            ->whereIn('property_id', $propertyIds)
            ->where('payment_settled', true)
            ->where(function ($query) use ($from, $to) {
                $query->where(function ($inner) use ($from, $to) {
                    $inner->whereNotNull('payment_due_on')
                        ->where('payment_due_on', '>=', $from)
                        ->where('payment_due_on', '<=', $to);
                })->orWhere(function ($inner) use ($from, $to) {
                    $inner->whereNull('payment_due_on')
                        ->where('start_date', '>=', $from)
                        ->where('start_date', '<=', $to);
                });
            })
            ->orderBy('id')
            ->get()
            ->groupBy('property_id')
            ->map(fn (Collection $lines) => $lines->map(fn (ServiceContract $contract) => [
                'id' => $contract->id,
                'title' => filled($contract->title) ? (string) $contract->title : ($contract->provider_name ?: 'عقد خدمة'),
                'amount' => bcadd((string) ($contract->annual_fee ?? '0'), '0', 2),
            ]));
    }

    private function net(string $earned, string $spent, string $services): string
    {
        return bcsub(bcsub($earned, $spent, 2), $services, 2);
    }

    /**
     * @param  array{income: string, expenses: string, services: string}  $row
     */
    private function hasMovement(array $row): bool
    {
        return bccomp($row['income'], '0', 2) !== 0
            || bccomp($row['expenses'], '0', 2) !== 0
            || bccomp($row['services'], '0', 2) !== 0;
    }
}
