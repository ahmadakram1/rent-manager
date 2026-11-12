<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Http\Requests\ExpenseRequest;
use App\Models\Expense;
use App\Models\Property;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\ArabicDate;
use App\Support\PrintDocument;
use App\Support\PropertyScope;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $propertyId = PropertyScope::requested($request->integer('property') ?: null);

        $today = now()->timezone('Asia/Dubai')->startOfDay();
        $currentYear = (int) $today->year;
        $currentMonth = (int) $today->month;
        $years = $this->years($currentYear);
        $year = $request->integer('year') ?: $currentYear;
        if (! in_array($year, $years, true)) {
            $year = $currentYear;
        }

        $fromMonth = $request->integer('from') ?: $currentMonth;
        $toMonth = $request->integer('to') ?: $currentMonth;
        if ($fromMonth < 1 || $fromMonth > 12) {
            $fromMonth = $currentMonth;
        }
        if ($toMonth < 1 || $toMonth > 12) {
            $toMonth = $currentMonth;
        }
        if ($fromMonth > $toMonth) {
            [$fromMonth, $toMonth] = [$toMonth, $fromMonth];
        }

        $start = Carbon::create($year, $fromMonth, 1, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $end = Carbon::create($year, $toMonth, 1, 0, 0, 0, 'Asia/Dubai')->endOfMonth()->toDateString();

        $expenses = PropertyScope::properties(Expense::query(), 'property_id')
            ->with(['property', 'unit'])
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->where('spent_on', '>=', $start)
            ->where('spent_on', '<=', $end)
            ->latest('spent_on')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Expenses/Index', [
            'filters' => [
                'property' => $propertyId ? (string) $propertyId : '',
                'year' => $year,
                'from' => $fromMonth,
                'to' => $toMonth,
            ],
            'years' => $years,
            'months' => collect(range(1, 12))->map(fn (int $month) => [
                'value' => $month,
                'label' => ArabicDate::month($month),
            ])->all(),
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'expenses' => [
                'data' => $expenses->getCollection()->map(fn (Expense $expense) => $this->row($expense))->values(),
                'prev' => $expenses->previousPageUrl(),
                'next' => $expenses->nextPageUrl(),
                'current' => $expenses->currentPage(),
                'last' => $expenses->lastPage(),
            ],
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function years(int $current): array
    {
        $found = [$current];
        foreach ([Expense::query()->min('spent_on'), Expense::query()->max('spent_on')] as $date) {
            if ($date) {
                $found[] = (int) substr((string) $date, 0, 4);
            }
        }

        return range(min($found), max($found));
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Expenses/Form', [
            'expense' => null,
            'categories' => ExpenseCategory::options(),
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => $this->units(),
            'selected_property' => PropertyScope::requested($request->integer('property') ?: null),
            'today' => today()->toDateString(),
        ]);
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        PropertyScope::authorizeProperty($request->integer('property_id'));
        $expense = Expense::query()->create($this->payload($request));
        $expense->load('property');
        ActivityLogger::record('created', 'expense', 'أُضيف مصروف '.$expense->title.' بمبلغ '.ActivityLogger::money($expense->amount).' درهم على '.$expense->property->name);

        return redirect()->route('expenses.index')->with('success', 'تم حفظ المصروف.');
    }

    public function show(Expense $expense): RedirectResponse
    {
        PropertyScope::authorizeExpense($expense);

        if (! request()->user()?->canEdit()) {
            return redirect()->route('expenses.index');
        }

        return redirect()->route('expenses.edit', $expense);
    }

    public function edit(Expense $expense): Response
    {
        PropertyScope::authorizeExpense($expense);

        return Inertia::render('Expenses/Form', [
            'expense' => [
                'id' => $expense->id,
                'property_id' => $expense->property_id,
                'unit_id' => $expense->unit_id,
                'category' => $expense->category->value,
                'category_detail' => $expense->category_detail,
                'title' => $expense->title,
                'payee' => $expense->payee,
                'amount' => (string) $expense->amount,
                'spent_on' => $expense->spent_on->toDateString(),
                'notes' => $expense->notes,
                'has_file' => filled($expense->file_path),
                'file_name' => $expense->file_name,
            ],
            'categories' => ExpenseCategory::options(),
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => $this->units(),
            'selected_property' => $expense->property_id,
            'today' => today()->toDateString(),
        ]);
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        PropertyScope::authorizeExpense($expense);
        PropertyScope::authorizeProperty($request->integer('property_id'));
        $expense->update($this->payload($request, $expense));
        $expense->load('property');
        ActivityLogger::record('updated', 'expense', 'عُدّل مصروف '.$expense->title.' بمبلغ '.ActivityLogger::money($expense->amount).' درهم على '.$expense->property->name);

        return redirect()->route('expenses.index')->with('success', 'تم تحديث المصروف.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        PropertyScope::authorizeExpense($expense);
        $expense->loadMissing('property');
        $summary = 'حُذف مصروف '.$expense->title.' بمبلغ '.ActivityLogger::money($expense->amount).' درهم على '.$expense->property->name;
        $expense->delete();
        ActivityLogger::record('deleted', 'expense', $summary);

        return redirect()->route('expenses.index')->with('success', 'تم حذف المصروف.');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Unit>
     */
    private function units()
    {
        return PropertyScope::units(Unit::query())->orderBy('label')->get(['id', 'property_id', 'label']);
    }

    private function row(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'title' => $expense->title,
            'category_label' => $expense->categoryLabel(),
            'property' => $expense->property->name,
            'unit' => $expense->unit?->label ?: 'العقار كامل',
            'payee' => $expense->payee,
            'amount' => (string) $expense->amount,
            'spent_on' => $expense->spent_on->toDateString(),
            'has_file' => filled($expense->file_path),
        ];
    }

    private function payload(ExpenseRequest $request, ?Expense $expense = null): array
    {
        $data = $request->safe()->except(['file']);
        $data['amount'] = bcadd((string) $request->input('amount'), '0', 2);
        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')->store('expenses', 'local');
            $data['file_name'] = $request->file('file')->getClientOriginalName();
        } elseif ($expense) {
            $data['file_path'] = $expense->file_path;
            $data['file_name'] = $expense->file_name;
        }

        return $data;
    }

    public function print(Expense $expense)
    {
        PropertyScope::authorizeExpense($expense);
        $expense->load(['property', 'unit']);

        $fields = [
            PrintDocument::field('Description', 'البيان', $expense->title),
            PrintDocument::field('Category', 'التصنيف', $expense->categoryLabel()),
            PrintDocument::field('Unit', 'الوحدة', $expense->unit?->label ?: 'العقار كامل'),
            PrintDocument::field('Payee', 'المستفيد', $expense->payee),
            PrintDocument::field('Date', 'التاريخ', PrintDocument::date($expense->spent_on)),
            PrintDocument::field('Amount', 'المبلغ', PrintDocument::money((string) $expense->amount)),
            PrintDocument::field('Attachment', 'المرفق', $expense->file_name),
        ];
        if (filled($expense->notes)) {
            $fields[] = PrintDocument::field('Notes', 'ملاحظات', $expense->notes);
        }

        return view('prints.sheet', [
            'title_ar' => 'فاتورة مصروف',
            'title_en' => 'Expense',
            'property' => $expense->property->name,
            'fields' => $fields,
        ]);
    }
}
