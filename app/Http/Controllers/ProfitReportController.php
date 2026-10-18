<?php

namespace App\Http\Controllers;

use App\Services\ProfitReportPdfService;
use App\Services\ProfitReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ProfitReportController extends Controller
{
    public function index(Request $request, ProfitReportService $reports): Response
    {
        $range = $this->range($request);

        if ($range['error']) {
            return Inertia::render('Profit/Report', [
                'from' => $range['from'],
                'to' => $range['to'],
                'rows' => [],
                'totals' => null,
                'range_error' => $range['error'],
            ]);
        }

        $report = $reports->build($range['from'], $range['to']);

        return Inertia::render('Profit/Report', [
            'from' => $range['from'],
            'to' => $range['to'],
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'range_error' => null,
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
     * @return array{from: string, to: string, error: ?string}
     */
    private function range(Request $request): array
    {
        $today = now()->timezone('Asia/Dubai')->startOfDay();
        $fromInput = $this->dateInput($request, 'from', $today->copy()->startOfMonth()->toDateString());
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
