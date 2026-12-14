<?php

namespace App\Http\Controllers\Admin\Report;

use App\Http\Controllers\Controller;
use App\Services\IncomeExpenseReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class IncomeExpenseReportController extends Controller
{
    protected string $layout = 'admin::pages.report.incomeExpense.';

    public function __construct(private IncomeExpenseReportService $reportService)
    {
        $this->middleware('permission:report-income-expense-view', [
            'only' => ['index', 'daily', 'monthly', 'report', 'details'],
        ]);
    }

    public function index(Request $request)
    {
        $this->validateFilters($request);
        return redirect()->route('admin-report-income-expense-daily', $request->query());
    }

    public function daily(Request $request)
    {
        $this->validateFilters($request);
        $range = $this->resolveDailyDateRange($request);
        return $this->renderReport($request, 'daily', $range);
    }

    public function monthly(Request $request)
    {
        $this->validateFilters($request);
        $range = $this->resolveMonthlyDateRange($request);
        return $this->renderReport($request, 'monthly', $range);
    }

    /** JSON endpoint for Excel export. It always returns the full filtered dataset. */
    public function report(Request $request)
    {
        $this->validateFilters($request);
        $viewMode = $request->get('view_mode', 'daily') === 'monthly' ? 'monthly' : 'daily';
        $range = $viewMode === 'monthly'
            ? $this->resolveMonthlyDateRange($request)
            : $this->resolveDailyDateRange($request);
        $filters = $this->extractFilters($request);
        $query = $this->reportService->query($range['from'], $range['to'], $filters);
        $grouping = $this->resolveGrouping($request);
        $rows = $grouping === 'grouped'
            ? $this->reportService->groupedRows(clone $query, $viewMode)
            : $this->reportService->allRows(clone $query);

        return response()->json([
            'status' => 'success',
            'viewMode' => $viewMode,
            'grouping' => $grouping,
            'from_date' => $range['from'],
            'to_date' => $range['to'],
            'summary' => $this->reportService->summary(clone $query),
            'rows' => $rows,
        ]);
    }

    /** JSON endpoint for the itemized transactions inside a daily/monthly period. */
    public function details(Request $request, string $period)
    {
        $this->validateFilters($request);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $period)) {
            try {
                $date = Carbon::createFromFormat('!Y-m-d', $period);
            } catch (\Throwable) {
                abort(404);
            }
            abort_unless($date && $date->format('Y-m-d') === $period, 404);
            $from = $to = $period;
        } elseif (preg_match('/^\d{4}-\d{2}$/', $period)) {
            try {
                $date = Carbon::createFromFormat('!Y-m', $period);
            } catch (\Throwable) {
                abort(404);
            }
            abort_unless($date && $date->format('Y-m') === $period, 404);
            $from = $date->copy()->startOfMonth()->format('Y-m-d');
            $to = $date->copy()->endOfMonth()->format('Y-m-d');
        } else {
            abort(404);
        }

        $query = $this->reportService->query($from, $to, $this->extractFilters($request));
        $date = Carbon::parse($period . (strlen($period) === 7 ? '-01' : ''));

        return response()->json([
            'status' => 'success',
            'period' => $period,
            'period_label' => strlen($period) === 7 ? $date->format('F Y') : $date->format('l, d F Y'),
            'summary' => $this->reportService->summary(clone $query),
            'rows' => $this->reportService->allRows(clone $query),
        ]);
    }

    private function renderReport(Request $request, string $viewMode, array $range)
    {
        $grouping = $this->resolveGrouping($request);
        $filters = $this->extractFilters($request);
        $query = $this->reportService->query($range['from'], $range['to'], $filters);
        $summary = $this->reportService->summary(clone $query);

        $rows = $grouping === 'grouped'
            ? $this->reportService->groupedRows(clone $query, $viewMode)
            : null;
        $ungroupedRows = $grouping === 'ungrouped'
            ? $this->reportService->paginatedRows(clone $query)
            : null;

        $options = $this->reportService->filterOptions();
        $year = $range['year'] ?? (int) Carbon::now()->year;

        return view($this->layout . 'index', [
            'viewMode' => $viewMode,
            'grouping' => $grouping,
            'routeName' => 'report-income-expense',
            'from_date' => $range['from'],
            'to_date' => $range['to'],
            'selectedYear' => $year,
            'from_month' => $range['from_month'] ?? (int) Carbon::now()->month,
            'to_month' => $range['to_month'] ?? (int) Carbon::now()->month,
            'availableYears' => range((int) Carbon::now()->year, (int) Carbon::now()->year - 4),
            'filters' => $filters,
            'summary' => $summary,
            'rows' => $rows,
            'ungroupedRows' => $ungroupedRows,
            'shops' => $options['shops'],
            'paymentMethods' => $options['paymentMethods'],
            'expenseTypes' => $options['expenseTypes'],
            'sources' => ['sales', 'other_income', 'staff_expense', 'stock_purchase'],
        ]);
    }

    private function validateFilters(Request $request): void
    {
        $request->validate([
            'view_mode' => 'nullable|in:daily,monthly',
            'grouping' => 'nullable|in:grouped,ungrouped',
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
            'preset' => 'nullable|in:today,yesterday,7days,30days,this_month,last_month',
            'year' => 'nullable|integer|min:1900|max:2200',
            'from_month' => 'nullable|integer|between:1,12',
            'to_month' => 'nullable|integer|between:1,12',
            'shop_id' => 'nullable|integer|min:1',
            'source' => 'nullable|in:all,sales,other_income,staff_expense,stock_purchase',
            'payment_method' => 'nullable|string|max:50',
            'expense_type' => 'nullable|in:all,Salary,Bonus,Deduction,Other',
            'search' => 'nullable|string|max:120',
        ]);
    }

    private function resolveGrouping(Request $request): string
    {
        return in_array($request->get('grouping', 'ungrouped'), ['grouped', 'ungrouped'], true)
            ? $request->get('grouping', 'ungrouped')
            : 'ungrouped';
    }

    private function resolveDailyDateRange(Request $request): array
    {
        $now = Carbon::now();
        $preset = $request->get('preset');

        if ($preset === 'today') {
            $from = $to = $now->format('Y-m-d');
        } elseif ($preset === 'yesterday') {
            $from = $to = $now->copy()->subDay()->format('Y-m-d');
        } elseif ($preset === '7days') {
            $from = $now->copy()->subDays(6)->format('Y-m-d');
            $to = $now->format('Y-m-d');
        } elseif ($preset === '30days') {
            $from = $now->copy()->subDays(29)->format('Y-m-d');
            $to = $now->format('Y-m-d');
        } elseif ($preset === 'this_month') {
            $from = $now->copy()->startOfMonth()->format('Y-m-d');
            $to = $now->format('Y-m-d');
        } elseif ($preset === 'last_month') {
            $lastMonth = $now->copy()->subMonth();
            $from = $lastMonth->copy()->startOfMonth()->format('Y-m-d');
            $to = $lastMonth->copy()->endOfMonth()->format('Y-m-d');
        } elseif (!$request->filled('from_date') && !$request->filled('to_date')) {
            $from = $to = $now->format('Y-m-d');
        } else {
            $from = $request->filled('from_date')
                ? $request->input('from_date')
                : $now->copy()->startOfMonth()->format('Y-m-d');
            $to = $request->filled('to_date')
                ? $request->input('to_date')
                : $now->copy()->endOfMonth()->format('Y-m-d');
        }

        return ['from' => $from, 'to' => $to];
    }

    private function resolveMonthlyDateRange(Request $request): array
    {
        $now = Carbon::now();
        $year = (int) ($request->filled('year') ? $request->input('year') : $now->year);
        $fromMonth = (int) ($request->filled('from_month') ? $request->input('from_month') : 1);
        $toMonth = (int) ($request->filled('to_month') ? $request->input('to_month') : 12);

        if (!$request->filled('from_month') && !$request->filled('to_month')) {
            $fromMonth = $toMonth = (int) $now->month;
        }

        $fromMonth = max(1, min(12, $fromMonth));
        $toMonth = max($fromMonth, min(12, $toMonth));

        return [
            'year' => $year,
            'from_month' => $fromMonth,
            'to_month' => $toMonth,
            'from' => Carbon::create($year, $fromMonth, 1)->startOfMonth()->format('Y-m-d'),
            'to' => Carbon::create($year, $toMonth, 1)->endOfMonth()->format('Y-m-d'),
        ];
    }

    private function extractFilters(Request $request): array
    {
        return [
            'shop_id' => $request->input('shop_id', ''),
            'source' => $request->input('source', 'all'),
            'payment_method' => $request->input('payment_method', 'all'),
            'expense_type' => $request->input('expense_type', 'all'),
            'search' => trim((string) $request->input('search', '')),
        ];
    }
}
