<?php

namespace App\Services;

use App\Enums\ExpenseType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class IncomeExpenseReportService
{
    private const SOURCES = ['sales', 'other_income', 'staff_expense', 'stock_purchase'];

    /**
     * Build one normalized transaction query from the application's payment
     * and expense ledgers. Each source stays isolated until the UNION so the
     * source-specific status, ownership, and relationship rules are explicit.
     */
    public function query(string $fromDate, string $toDate, array $filters): Builder
    {
        $sourceFilter = $filters['source'] ?? 'all';
        $sources = $sourceFilter === 'all' ? self::SOURCES : [$sourceFilter];
        $expenseType = $filters['expense_type'] ?? 'all';
        if ($expenseType !== 'all' && $sourceFilter === 'all') {
            $sources = ['staff_expense'];
        }

        $branches = [];
        foreach ($sources as $source) {
            $branches[] = match ($source) {
                'sales' => $this->salesPayments($fromDate, $toDate, $filters),
                'other_income' => $this->otherIncomePayments($fromDate, $toDate, $filters),
                'staff_expense' => $this->staffExpenses($fromDate, $toDate, $filters),
                'stock_purchase' => $this->purchasePayments($fromDate, $toDate, $filters),
            };
        }

        $union = array_shift($branches);
        foreach ($branches as $branch) {
            $union->unionAll($branch);
        }

        $query = DB::query()->fromSub($union, 'income_expense_rows');

        if (!empty($filters['shop_id'])) {
            $query->where('shop_id', (int) $filters['shop_id']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('reference', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('shop_name', 'like', $like)
                    ->orWhere('payment_method', 'like', $like)
                    ->orWhere('expense_type', 'like', $like)
                    ->orWhere('source_label', 'like', $like);
            });
        }

        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $method = mb_strtolower(trim((string) $filters['payment_method']));
            $query->whereRaw('LOWER(COALESCE(payment_method, ?)) = ?', ['', $method]);
            $query->whereIn('source_key', ['sales', 'other_income', 'stock_purchase']);
        }

        if ($expenseType !== 'all') {
            $query->where('source_key', 'staff_expense')
                ->whereRaw('LOWER(expense_type) = ?', [mb_strtolower($expenseType)]);
        }

        return $query;
    }

    public function summary(Builder $query): array
    {
        $row = (clone $query)->selectRaw(<<<'SQL'
            COUNT(*) as transactions_count,
            COALESCE(SUM(income_amount), 0) as total_income,
            COALESCE(SUM(CASE WHEN source_key = 'sales' THEN income_amount ELSE 0 END), 0) as sales_income,
            COALESCE(SUM(CASE WHEN source_key = 'other_income' THEN income_amount ELSE 0 END), 0) as other_income,
            COALESCE(SUM(CASE WHEN source_key = 'staff_expense' AND expense_amount > 0 THEN expense_amount ELSE 0 END), 0) as staff_expense_gross,
            COALESCE(SUM(CASE WHEN source_key = 'staff_expense' AND expense_amount < 0 THEN -expense_amount ELSE 0 END), 0) as staff_deductions,
            COALESCE(SUM(CASE WHEN source_key = 'staff_expense' THEN expense_amount ELSE 0 END), 0) as staff_expenses,
            COALESCE(SUM(CASE WHEN source_key = 'stock_purchase' THEN expense_amount ELSE 0 END), 0) as stock_purchase_expenses,
            COALESCE(SUM(expense_amount), 0) as total_expenses,
            COALESCE(SUM(income_amount - expense_amount), 0) as net_cash_movement
        SQL)->first();

        $counts = (clone $query)
            ->select('source_key')
            ->selectRaw('COUNT(*) as row_count')
            ->groupBy('source_key')
            ->pluck('row_count', 'source_key');

        return [
            'transactions_count' => (int) ($row->transactions_count ?? 0),
            'total_income' => (float) ($row->total_income ?? 0),
            'sales_income' => (float) ($row->sales_income ?? 0),
            'other_income' => (float) ($row->other_income ?? 0),
            'staff_expense_gross' => (float) ($row->staff_expense_gross ?? 0),
            'staff_deductions' => (float) ($row->staff_deductions ?? 0),
            'staff_expenses' => (float) ($row->staff_expenses ?? 0),
            'stock_purchase_expenses' => (float) ($row->stock_purchase_expenses ?? 0),
            'total_expenses' => (float) ($row->total_expenses ?? 0),
            'net_cash_movement' => (float) ($row->net_cash_movement ?? 0),
            'source_counts' => [
                'sales' => (int) ($counts['sales'] ?? 0),
                'other_income' => (int) ($counts['other_income'] ?? 0),
                'staff_expense' => (int) ($counts['staff_expense'] ?? 0),
                'stock_purchase' => (int) ($counts['stock_purchase'] ?? 0),
            ],
        ];
    }

    public function groupedRows(Builder $query, string $viewMode): array
    {
        $periodLength = $viewMode === 'monthly' ? 7 : 10;
        $rows = (clone $query)
            ->selectRaw("SUBSTR(transaction_date, 1, {$periodLength}) as period_key")
            ->selectRaw(<<<'SQL'
                COUNT(*) as transactions_count,
                COALESCE(SUM(income_amount), 0) as total_income,
                COALESCE(SUM(CASE WHEN source_key = 'sales' THEN income_amount ELSE 0 END), 0) as sales_income,
                COALESCE(SUM(CASE WHEN source_key = 'other_income' THEN income_amount ELSE 0 END), 0) as other_income,
                COALESCE(SUM(CASE WHEN source_key = 'staff_expense' THEN expense_amount ELSE 0 END), 0) as staff_expenses,
                COALESCE(SUM(CASE WHEN source_key = 'stock_purchase' THEN expense_amount ELSE 0 END), 0) as stock_purchase_expenses,
                COALESCE(SUM(expense_amount), 0) as total_expenses,
                COALESCE(SUM(income_amount - expense_amount), 0) as net_cash_movement
            SQL)
            ->groupBy('period_key')
            ->orderByDesc('period_key')
            ->get();

        return $rows->values()->map(function ($row, $index) use ($viewMode) {
            $period = (string) $row->period_key;
            $date = Carbon::parse($period . ($viewMode === 'monthly' ? '-01' : ''));

            return [
                'index' => $index + 1,
                'period_key' => $period,
                'period_label' => $viewMode === 'monthly'
                    ? $this->monthLabel($date)
                    : $date->format('Y-m-d'),
                'day_name' => $viewMode === 'daily'
                    ? __('income_expense_report.days.' . strtolower($date->format('D')))
                    : null,
                'transactions_count' => (int) $row->transactions_count,
                'total_income' => (float) $row->total_income,
                'sales_income' => (float) $row->sales_income,
                'other_income' => (float) $row->other_income,
                'staff_expenses' => (float) $row->staff_expenses,
                'stock_purchase_expenses' => (float) $row->stock_purchase_expenses,
                'total_expenses' => (float) $row->total_expenses,
                'net_cash_movement' => (float) $row->net_cash_movement,
            ];
        })->all();
    }

    public function allRows(Builder $query): array
    {
        return (clone $query)
            ->orderByDesc('transaction_date')
            ->orderBy('source_key')
            ->orderByDesc('id')
            ->get()
            ->values()
            ->map(fn ($row, $index) => $this->formatRow($row, $index + 1))
            ->all();
    }

    public function paginatedRows(Builder $query, int $perPage = 50)
    {
        $paginator = (clone $query)
            ->orderByDesc('transaction_date')
            ->orderBy('source_key')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $paginator->setCollection($paginator->getCollection()->values()->map(
            fn ($row, $index) => $this->formatRow($row, ($paginator->currentPage() - 1) * $paginator->perPage() + $index + 1)
        ));

        return $paginator;
    }

    public function filterOptions(): array
    {
        $methods = collect();
        foreach (['order_payments', 'other_income_payments', 'purchase_payments'] as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $methods = $methods->merge(DB::table($table)
                    ->whereNull('deleted_at')
                    ->whereNotNull('payment_method')
                    ->where('payment_method', '<>', '')
                    ->distinct()
                    ->pluck('payment_method'));
            }
        }
        if (DB::getSchemaBuilder()->hasTable('orders')) {
            $methods = $methods->merge(DB::table('orders')
                ->whereNull('deleted_at')
                ->whereNotNull('pay_way')
                ->where('pay_way', '<>', '')
                ->distinct()
                ->pluck('pay_way'));
        }

        return [
            'shops' => DB::table('shops')->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => $methods->unique(fn ($method) => mb_strtolower((string) $method))->sort()->values(),
            'expenseTypes' => ExpenseType::cases(),
        ];
    }

    private function salesPayments(string $fromDate, string $toDate, array $filters): Builder
    {
        $date = 'COALESCE(order_payments.payment_date, order_payments.created_at)';
        $query = DB::table('order_payments')
            ->join('orders', 'orders.id', '=', 'order_payments.order_id')
            ->leftJoin('shops', 'shops.id', '=', 'orders.shop_id')
            ->leftJoin('customers', 'customers.id', '=', 'orders.customer_id')
            ->whereNull('order_payments.deleted_at')
            ->whereNull('orders.deleted_at')
            ->whereRaw("LOWER(COALESCE(orders.payment_status, '')) NOT IN ('cancel', 'cancelled', 'canceled')");

        $this->dateRange($query, $date, $fromDate, $toDate);
        $this->shopFilter($query, 'orders.shop_id', $filters);
        $this->ownerFilter($query, 'orders.created_by');
        $this->paymentMethodFilter($query, "COALESCE(NULLIF(order_payments.payment_method, ''), orders.pay_way)", $filters);
        $this->searchFilter($query, $filters, [
            'orders.invoice_number', 'orders.remark', 'order_payments.note',
            'customers.name', 'customers.phone', 'shops.name', 'order_payments.amount',
        ]);

        return $query->selectRaw(<<<'SQL'
            order_payments.id as id,
            'sales' as source_key,
            ? as source_label,
            DATE(COALESCE(order_payments.payment_date, order_payments.created_at)) as transaction_date,
            orders.invoice_number as reference,
            COALESCE(NULLIF(order_payments.note, ''), orders.remark) as description,
            orders.shop_id as shop_id,
            shops.name as shop_name,
            COALESCE(NULLIF(order_payments.payment_method, ''), orders.pay_way) as payment_method,
            NULL as expense_type,
            order_payments.amount as income_amount,
            0 as expense_amount
        SQL, [__('income_expense_report.source.sales')]);
    }

    private function otherIncomePayments(string $fromDate, string $toDate, array $filters): Builder
    {
        $date = 'COALESCE(other_income_payments.payment_date, other_income_payments.created_at)';
        $query = DB::table('other_income_payments')
            ->join('other_incomes', 'other_incomes.id', '=', 'other_income_payments.other_income_id')
            ->leftJoin('other_income_categories', 'other_income_categories.id', '=', 'other_incomes.category_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'other_incomes.supplier_id')
            ->leftJoin('shops', 'shops.id', '=', 'other_incomes.shop_id')
            ->whereNull('other_income_payments.deleted_at')
            ->whereNull('other_incomes.deleted_at')
            ->where('other_incomes.status', 1);

        $this->dateRange($query, $date, $fromDate, $toDate);
        $this->shopFilter($query, 'other_incomes.shop_id', $filters);
        $this->ownerFilter($query, 'other_incomes.created_by');
        $this->paymentMethodFilter($query, 'other_income_payments.payment_method', $filters);
        $this->searchFilter($query, $filters, [
            'other_incomes.title', 'other_incomes.reference_no', 'other_incomes.description',
            'other_income_payments.payment_number', 'other_income_payments.reference_no',
            'other_income_payments.note', 'other_income_categories.name', 'suppliers.name',
            'shops.name', 'other_income_payments.amount',
        ]);

        return $query->selectRaw(<<<'SQL'
            other_income_payments.id as id,
            'other_income' as source_key,
            ? as source_label,
            DATE(COALESCE(other_income_payments.payment_date, other_income_payments.created_at)) as transaction_date,
            COALESCE(NULLIF(other_income_payments.payment_number, ''), other_incomes.reference_no) as reference,
            COALESCE(NULLIF(other_income_payments.note, ''), other_incomes.title, other_income_categories.name) as description,
            other_incomes.shop_id as shop_id,
            shops.name as shop_name,
            other_income_payments.payment_method as payment_method,
            NULL as expense_type,
            other_income_payments.amount as income_amount,
            0 as expense_amount
        SQL, [__('income_expense_report.source.other_income')]);
    }

    private function staffExpenses(string $fromDate, string $toDate, array $filters): Builder
    {
        $query = DB::table('staff_expenses')
            ->leftJoin('staffs', 'staffs.id', '=', 'staff_expenses.staff_id')
            ->leftJoin('shops', 'shops.id', '=', 'staff_expenses.shop_id')
            ->whereNull('staff_expenses.deleted_at')
            ->where('staff_expenses.status', 1);

        $this->dateRange($query, 'staff_expenses.expense_date', $fromDate, $toDate);
        $this->shopFilter($query, 'staff_expenses.shop_id', $filters);
        $this->ownerFilter($query, 'staff_expenses.created_by');
        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $query->whereRaw('1 = 0');
        }
        if (($filters['expense_type'] ?? 'all') !== 'all') {
            $query->whereRaw('LOWER(staff_expenses.type) = ?', [mb_strtolower((string) $filters['expense_type'])]);
        }
        $this->searchFilter($query, $filters, [
            'staff_expenses.description', 'staff_expenses.type', 'staff_expenses.amount',
            'staffs.name', 'staffs.phone_number', 'shops.name',
        ]);

        return $query->selectRaw(<<<'SQL'
            staff_expenses.id as id,
            'staff_expense' as source_key,
            ? as source_label,
            DATE(staff_expenses.expense_date) as transaction_date,
            CAST(staff_expenses.id AS CHAR) as reference,
            COALESCE(NULLIF(staff_expenses.description, ''), staffs.name) as description,
            staff_expenses.shop_id as shop_id,
            shops.name as shop_name,
            NULL as payment_method,
            staff_expenses.type as expense_type,
            0 as income_amount,
            CASE WHEN LOWER(staff_expenses.type) = 'deduction' THEN -staff_expenses.amount ELSE staff_expenses.amount END as expense_amount
        SQL, [__('income_expense_report.source.staff_expense')]);
    }

    private function purchasePayments(string $fromDate, string $toDate, array $filters): Builder
    {
        $date = 'COALESCE(purchase_payments.payment_date, purchase_payments.created_at)';
        $query = DB::table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->leftJoin('shops', 'shops.id', '=', 'purchases.shop_id')
            ->whereNull('purchase_payments.deleted_at')
            ->whereNull('purchases.deleted_at')
            ->where('purchases.status', 1);

        $this->dateRange($query, $date, $fromDate, $toDate);
        $this->shopFilter($query, 'purchases.shop_id', $filters);
        $this->ownerFilter($query, 'purchases.created_by');
        $this->paymentMethodFilter($query, 'purchase_payments.payment_method', $filters);
        $this->searchFilter($query, $filters, [
            'purchases.purchase_number', 'purchases.reference_no', 'purchases.remark',
            'purchase_payments.payment_number', 'purchase_payments.reference_no',
            'purchase_payments.note', 'suppliers.name', 'shops.name', 'purchase_payments.amount',
        ]);

        return $query->selectRaw(<<<'SQL'
            purchase_payments.id as id,
            'stock_purchase' as source_key,
            ? as source_label,
            DATE(COALESCE(purchase_payments.payment_date, purchase_payments.created_at)) as transaction_date,
            COALESCE(NULLIF(purchase_payments.payment_number, ''), purchases.purchase_number) as reference,
            COALESCE(NULLIF(purchase_payments.note, ''), purchases.remark, suppliers.name) as description,
            purchases.shop_id as shop_id,
            shops.name as shop_name,
            purchase_payments.payment_method as payment_method,
            NULL as expense_type,
            0 as income_amount,
            purchase_payments.amount as expense_amount
        SQL, [__('income_expense_report.source.stock_purchase')]);
    }

    private function dateRange(Builder $query, string $expression, string $fromDate, string $toDate): void
    {
        $query->whereRaw("DATE({$expression}) >= ?", [$fromDate])
            ->whereRaw("DATE({$expression}) <= ?", [$toDate]);
    }

    private function shopFilter(Builder $query, string $column, array $filters): void
    {
        if (!empty($filters['shop_id'])) {
            $query->where($column, (int) $filters['shop_id']);
        }
    }

    private function paymentMethodFilter(Builder $query, string $expression, array $filters): void
    {
        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $query->whereRaw("LOWER({$expression}) = ?", [mb_strtolower(trim((string) $filters['payment_method']))]);
        }
    }

    private function searchFilter(Builder $query, array $filters, array $columns): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search === '') {
            return;
        }

        $like = '%' . $search . '%';
        $query->where(function (Builder $nested) use ($columns, $like) {
            foreach ($columns as $index => $column) {
                $index === 0
                    ? $nested->where($column, 'like', $like)
                    : $nested->orWhere($column, 'like', $like);
            }
        });
    }

    private function ownerFilter(Builder $query, string $column): void
    {
        $user = auth()->user();
        if ($user instanceof User && !$user->hasFullDataAccess()) {
            $query->where($column, $user->id);
        }
    }

    private function formatRow(object $row, int $index): array
    {
        $date = $row->transaction_date ? Carbon::parse($row->transaction_date) : null;
        $income = (float) $row->income_amount;
        $expense = (float) $row->expense_amount;

        return [
            'index' => $index,
            'row_key' => $row->source_key . ':' . $row->id,
            'id' => (int) $row->id,
            'source_key' => $row->source_key,
            'source_label' => $row->source_label,
            'transaction_date' => $date?->format('Y-m-d'),
            'transaction_date_formatted' => $date?->format('d M Y') ?? '—',
            'reference' => $row->reference ?: ('#' . $row->id),
            'description' => $row->description ?: $row->source_label,
            'shop_id' => $row->shop_id ? (int) $row->shop_id : null,
            'shop_name' => $row->shop_name ?: __('income_expense_report.filter.head_office'),
            'payment_method' => $row->payment_method ?: '—',
            'expense_type' => $row->expense_type,
            'expense_type_label' => $row->expense_type
                ? __('staff_expense.type.' . strtolower((string) $row->expense_type))
                : '—',
            'income_amount' => $income,
            'expense_amount' => $expense,
            'net_amount' => $income - $expense,
        ];
    }

    private function monthLabel(Carbon $date): string
    {
        $month = (int) $date->month;
        $year = $date->year;
        return app()->getLocale() === 'km'
            ? __('income_expense_report.months.' . $month) . ' ' . $year
            : $date->format('F Y');
    }
}
