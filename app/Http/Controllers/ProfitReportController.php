<?php

namespace App\Http\Controllers;

use App\Models\Check;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\ServiceContract;
use App\Models\Unit;
use App\Services\IncomeService;
use App\Services\ProfitReportPdfService;
use App\Services\ProfitReportService;
use App\Support\ArabicDate;
use App\Support\PropertyScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ProfitReportController extends Controller
{
    public function index(Request $request, ProfitReportService $reports, IncomeService $income): Response
    {
        $range = $this->range($request);
        $summary = $this->summary($request, $income);

        if ($range['error']) {
            return Inertia::render('Profit/Report', [
                'from' => $range['from'],
                'to' => $range['to'],
                'rows' => [],
                'totals' => null,
                'range_error' => $range['error'],
                'summary' => $summary,
            ]);
        }

        $report = $reports->build($range['from'], $range['to']);

        return Inertia::render('Profit/Report', [
            'from' => $range['from'],
            'to' => $range['to'],
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'range_error' => null,
            'summary' => $summary,
        ]);
    }

    public function pdf(Request $request, ProfitReportService $reports, ProfitReportPdfService $pdfs): HttpResponse
    {
        $range = $this->range($request);

        if ($range['error']) {
            return redirect()->route('profit-report', [
                'from' => $range['from'],
                'to' => $range['to'],
            ]);
        }

        $binary = $pdfs->render($range['from'], $range['to'], $reports->build($range['from'], $range['to']));
        $fallback = 'profit-report-'.$range['from'].'-'.$range['to'].'.pdf';
        $name = 'تقرير-الربح-'.$range['from'].'-'.$range['to'].'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($name),
        ]);
    }

    public function print(Request $request, ProfitReportService $reports, ProfitReportPdfService $pdfs)
    {
        $range = $this->range($request);

        if ($range['error']) {
            return redirect()->route('profit-report', [
                'from' => $range['from'],
                'to' => $range['to'],
            ]);
        }

        return response()->view('profit.print', $pdfs->viewData(
            $range['from'],
            $range['to'],
            $reports->build($range['from'], $range['to']),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Request $request, IncomeService $income): array
    {
        $income->limitTo(PropertyScope::ids($request->user()));
        $propertyId = PropertyScope::requested($request->integer('summary_property') ?: null);
        $units = $propertyId
            ? PropertyScope::units(Unit::query())->where('property_id', $propertyId)->orderBy('label')->get(['id', 'label'])
            : collect();
        $unitId = $request->integer('summary_unit') ?: null;
        if ($unitId && ! $units->contains(fn (Unit $unit) => $unit->id === $unitId)) {
            $unitId = null;
        }

        $today = now()->timezone('Asia/Dubai')->startOfDay();
        $currentYear = (int) $today->year;
        $currentMonth = (int) $today->month;
        $years = $this->years($currentYear);
        $year = $request->integer('summary_year') ?: $currentYear;
        if (! in_array($year, $years, true)) {
            $year = $currentYear;
        }

        $fromMonth = $request->integer('summary_from') ?: $currentMonth;
        $toMonth = $request->integer('summary_to') ?: $currentMonth;
        if ($fromMonth < 1 || $fromMonth > 12) {
            $fromMonth = $currentMonth;
        }
        if ($toMonth < 1 || $toMonth > 12) {
            $toMonth = $currentMonth;
        }
        if ($fromMonth > $toMonth) {
            [$fromMonth, $toMonth] = [$toMonth, $fromMonth];
        }

        $monthStart = Carbon::create($year, $fromMonth, 1, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $monthEnd = Carbon::create($year, $toMonth, 1, 0, 0, 0, 'Asia/Dubai')->endOfMonth()->toDateString();
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $yearEnd = Carbon::create($year, 12, 31, 0, 0, 0, 'Asia/Dubai')->toDateString();
        $monthIncome = $income->between($monthStart, $monthEnd, $propertyId, $unitId);
        $yearIncome = $income->between($yearStart, $yearEnd, $propertyId, $unitId);
        $monthExpenses = $income->expensesBetween($monthStart, $monthEnd, $propertyId, $unitId);
        $yearExpenses = $income->expensesBetween($yearStart, $yearEnd, $propertyId, $unitId);
        $monthServices = $income->servicesBetween($monthStart, $monthEnd, $propertyId, $unitId);
        $yearServices = $income->servicesBetween($yearStart, $yearEnd, $propertyId, $unitId);
        $fromName = ArabicDate::month($fromMonth);
        $toName = ArabicDate::month($toMonth);

        return [
            'month_income' => $monthIncome,
            'year_income' => $yearIncome,
            'month_expenses' => $monthExpenses,
            'year_expenses' => $yearExpenses,
            'month_services' => $monthServices,
            'year_services' => $yearServices,
            'month_net' => bcsub(bcsub($monthIncome, $monthExpenses, 2), $monthServices, 2),
            'year_net' => bcsub(bcsub($yearIncome, $yearExpenses, 2), $yearServices, 2),
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
            'units' => $units->values(),
            'property' => $propertyId,
            'unit' => $unitId,
            'years' => $years,
            'months' => collect(range(1, 12))->map(fn (int $month) => [
                'value' => $month,
                'label' => ArabicDate::month($month),
            ])->all(),
            'year' => $year,
            'from' => $fromMonth,
            'to' => $toMonth,
            'period_title' => $fromMonth === $toMonth ? 'صافي الربح الشهري' : 'صافي الربح للفترة',
            'period_label' => $fromMonth === $toMonth ? "{$fromName} {$year}" : "من {$fromName} إلى {$toName} {$year}",
            'year_label' => "سنة {$year}",
        ];
    }

    /**
     * @return array<int, int>
     */
    private function years(int $current): array
    {
        $dates = [
            Payment::query()->min('paid_on'),
            Payment::query()->max('paid_on'),
            Check::query()->whereNotNull('settled_on')->min('settled_on'),
            Check::query()->whereNotNull('settled_on')->max('settled_on'),
            Expense::query()->min('spent_on'),
            Expense::query()->max('spent_on'),
            ServiceContract::query()->where('payment_settled', true)->whereNotNull('payment_due_on')->min('payment_due_on'),
            ServiceContract::query()->where('payment_settled', true)->whereNotNull('payment_due_on')->max('payment_due_on'),
            ServiceContract::query()->where('payment_settled', true)->whereNull('payment_due_on')->min('start_date'),
            ServiceContract::query()->where('payment_settled', true)->whereNull('payment_due_on')->max('start_date'),
        ];

        $found = [$current];
        foreach ($dates as $date) {
            if ($date) {
                $found[] = (int) substr((string) $date, 0, 4);
            }
        }

        return range(min($found), max($found));
    }

    /**
     * @return array{from: string, to: string, error: ?string}
     */
    private function range(Request $request): array
    {
        $today = now()->timezone('Asia/Dubai')->startOfDay();
        $fromInput = $this->dateInput($request, 'from', $today->copy()->startOfYear()->toDateString());
        $toInput = $this->dateInput($request, 'to', $today->toDateString());

        $validator = Validator::make(
            ['from' => $fromInput, 'to' => $toInput],
            [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ],
            [
                'from.required' => 'تاريخ «من» مطلوب.',
                'to.required' => 'تاريخ «إلى» مطلوب.',
                'from.date_format' => 'تاريخ «من» غير صالح.',
                'to.date_format' => 'تاريخ «إلى» غير صالح.',
                'to.after_or_equal' => 'تاريخ «من» يجب أن يكون قبل تاريخ «إلى» أو في اليوم نفسه.',
            ],
        );

        if ($validator->fails()) {
            return [
                'from' => $fromInput,
                'to' => $toInput,
                'error' => $validator->errors()->first(),
            ];
        }

        return [
            'from' => Carbon::parse($fromInput, 'Asia/Dubai')->toDateString(),
            'to' => Carbon::parse($toInput, 'Asia/Dubai')->toDateString(),
            'error' => null,
        ];
    }

    private function dateInput(Request $request, string $key, string $fallback): string
    {
        if (! $request->query->has($key)) {
            return $fallback;
        }

        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}
