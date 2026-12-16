<?php

namespace App\Services;

use App\Enums\ExpenseType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IncomeExpenseReportService
{
    private const SOURCES = ['order_income', 'other_income', 'staff_expense'];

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
                'order_income' => $this->orderIncome($fromDate, $toDate, $filters),
                'other_income' => $this->otherIncomes($fromDate, $toDate, $filters),
                'staff_expense' => $this->staffExpenses($fromDate, $toDate, $filters),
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

        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $method = mb_strtolower(trim((string) $filters['payment_method']));
            $query->whereRaw('LOWER(COALESCE(payment_method, ?)) = ?', ['', $method]);
            $query->whereIn('source_key', ['order_income', 'other_income']);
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
            COALESCE(SUM(CASE WHEN source_key = 'order_income' THEN income_amount ELSE 0 END), 0) as order_income,
            COALESCE(SUM(CASE WHEN source_key = 'other_income' THEN income_amount ELSE 0 END), 0) as other_income,
            COALESCE(SUM(CASE WHEN source_key = 'staff_expense' AND expense_amount > 0 THEN expense_amount ELSE 0 END), 0) as staff_expense_gross,
            COALESCE(SUM(CASE WHEN source_key = 'staff_expense' AND expense_amount < 0 THEN -expense_amount ELSE 0 END), 0) as staff_deductions,
            COALESCE(SUM(CASE WHEN source_key = 'staff_expense' THEN expense_amount ELSE 0 END), 0) as staff_expenses,
            COALESCE(SUM(expense_amount), 0) as total_expenses,
            COALESCE(SUM(income_amount - expense_amount), 0) as net_income
        SQL)->first();

        $counts = (clone $query)
            ->select('source_key')
            ->selectRaw('COUNT(*) as row_count')
            ->groupBy('source_key')
            ->pluck('row_count', 'source_key');

        $orderIncome = round((float) ($row->order_income ?? 0), 2);
        $otherIncome = round((float) ($row->other_income ?? 0), 2);
        $totalIncome = round($orderIncome + $otherIncome, 2);
        $staffExpenses = round((float) ($row->staff_expenses ?? 0), 2);
        $totalExpenses = $staffExpenses;
        $netIncome = round($totalIncome - $totalExpenses, 2);

        return [
            'transactions_count' => (int) ($row->transactions_count ?? 0),
            'total_income' => $totalIncome,
            'order_income' => $orderIncome,
            'other_income' => $otherIncome,
            'staff_expense_gross' => round((float) ($row->staff_expense_gross ?? 0), 2),
            'staff_deductions' => round((float) ($row->staff_deductions ?? 0), 2),
            'staff_expenses' => $staffExpenses,
            'total_expenses' => $totalExpenses,
            'net_income' => $netIncome,
            'source_counts' => [
                'order_income' => (int) ($counts['order_income'] ?? 0),
                'other_income' => (int) ($counts['other_income'] ?? 0),
                'staff_expense' => (int) ($counts['staff_expense'] ?? 0),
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
                COALESCE(SUM(CASE WHEN source_key = 'order_income' THEN income_amount ELSE 0 END), 0) as order_income,
                COALESCE(SUM(CASE WHEN source_key = 'other_income' THEN income_amount ELSE 0 END), 0) as other_income,
                COALESCE(SUM(CASE WHEN source_key = 'staff_expense' THEN expense_amount ELSE 0 END), 0) as staff_expenses,
                COALESCE(SUM(expense_amount), 0) as total_expenses,
                COALESCE(SUM(income_amount - expense_amount), 0) as net_income
            SQL)
            ->groupBy('period_key')
            ->orderByDesc('period_key')
            ->get();

        return $rows->values()->map(function ($row, $index) use ($viewMode) {
            $period = (string) $row->period_key;
            $date = Carbon::parse($period . ($viewMode === 'monthly' ? '-01' : ''));
            $orderIncome = round((float) $row->order_income, 2);
            $otherIncome = round((float) $row->other_income, 2);
            $totalIncome = round($orderIncome + $otherIncome, 2);
            $staffExpenses = round((float) $row->staff_expenses, 2);
            $totalExpenses = $staffExpenses;
            $netIncome = round($totalIncome - $totalExpenses, 2);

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
                'total_income' => $totalIncome,
                'order_income' => $orderIncome,
                'other_income' => $otherIncome,
                'staff_expenses' => $staffExpenses,
                'total_expenses' => $totalExpenses,
                'net_income' => $netIncome,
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
        if (Schema::hasTable('other_income_payments')) {
            $methods = $methods->merge(DB::table('other_income_payments')
                ->whereNull('deleted_at')
                ->whereNotNull('payment_method')
                ->where('payment_method', '<>', '')
                ->distinct()
                ->pluck('payment_method'));
        }
        if (Schema::hasTable('orders')) {
            $methods = $methods->merge(DB::table('orders')
                ->whereNull('deleted_at')
                ->whereRaw("LOWER(COALESCE(payment_status, '')) NOT IN ('cancel', 'cancelled', 'canceled')")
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

    private function orderIncome(string $fromDate, string $toDate, array $filters): Builder
    {
        $costExpr = Schema::hasColumn('products', 'cost') ? 'COALESCE(products.cost, 0)' : '0';
        $sellExpr = $this->orderSellingPriceExpression();
        $qtyExpr = 'COALESCE(order_details.qty, 0)';
        $marginExpr = "(({$sellExpr} - {$costExpr}) * {$qtyExpr})";

        $query = DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_details.product_id')
            ->leftJoin('shops', 'shops.id', '=', 'orders.shop_id')
            ->leftJoin('customers', 'customers.id', '=', 'orders.customer_id')
            ->whereNull('orders.deleted_at')
            ->whereNull('order_details.deleted_at')
            ->whereNotNull('orders.order_date')
            ->whereRaw("LOWER(COALESCE(orders.payment_status, '')) NOT IN ('cancel', 'cancelled', 'canceled')")
            ->where(function (Builder $productScope) {
                $productScope->where('order_details.type', 'product')
                    ->orWhere(function (Builder $legacy) {
                        $legacy->whereNull('order_details.type')
                            ->whereNull('order_details.service_id');
                    });
            });

        if (Schema::hasColumn('order_details', 'is_bonus')) {
            $query->whereRaw('COALESCE(order_details.is_bonus, 0) = 0');
        }

        $this->dateRange($query, 'orders.order_date', $fromDate, $toDate);
        $this->shopFilter($query, 'orders.shop_id', $filters);
        $this->ownerFilter($query, 'orders.created_by');
        $this->paymentMethodFilter($query, "COALESCE(NULLIF(orders.pay_way, ''), '')", $filters);

        $searchColumns = ['orders.invoice_number', 'orders.remark', 'products.name', 'customers.name', 'shops.name', 'orders.pay_way'];
        if (Schema::hasColumn('customers', 'phone')) {
            $searchColumns[] = 'customers.phone';
        }
        if (Schema::hasColumn('products', 'code')) {
            $searchColumns[] = 'products.code';
        }
        $this->searchFilter($query, $filters, $searchColumns);

        return $query->selectRaw(<<<SQL
            order_details.id as id,
            'order_income' as source_key,
            ? as source_label,
            DATE(orders.order_date) as transaction_date,
            orders.invoice_number as reference,
            COALESCE(NULLIF(products.name, ''), NULLIF(orders.remark, ''), customers.name) as description,
            orders.shop_id as shop_id,
            shops.name as shop_name,
            NULLIF(orders.pay_way, '') as payment_method,
            NULL as expense_type,
            {$sellExpr} as selling_price,
            {$costExpr} as product_cost,
            {$qtyExpr} as item_qty,
            {$marginExpr} as income_amount,
            0 as expense_amount
        SQL, [__('income_expense_report.source.order_income')]);
    }

    private function orderSellingPriceExpression(): string
    {
        $hasPricingMethod = Schema::hasColumn('order_details', 'pricing_method');
        $hasUnitPrice = Schema::hasColumn('order_details', 'unit_price');
        $hasDiscount = Schema::hasColumn('order_details', 'product_discount');
        $hasDiscountType = Schema::hasColumn('order_details', 'product_discount_type');

        $basePrice = 'COALESCE(order_details.price, 0)';
        $clauses = [];

        if ($hasPricingMethod && $hasUnitPrice) {
            $clauses[] = "WHEN order_details.pricing_method = 'auto_unit_price_v1' AND order_details.unit_price IS NOT NULL THEN (CASE WHEN order_details.unit_price < 0 THEN 0 ELSE order_details.unit_price END)";
        }

        if ($hasDiscount && $hasDiscountType) {
            $clauses[] = "WHEN LOWER(COALESCE(order_details.product_discount_type, '')) = 'percent' THEN (CASE WHEN ({$basePrice} - ({$basePrice} * COALESCE(order_details.product_discount, 0) / 100.0)) < 0 THEN 0 ELSE ({$basePrice} - ({$basePrice} * COALESCE(order_details.product_discount, 0) / 100.0)) END)";
            $clauses[] = "WHEN LOWER(COALESCE(order_details.product_discount_type, '')) = 'usd' THEN (CASE WHEN ({$basePrice} - COALESCE(order_details.product_discount, 0)) < 0 THEN 0 ELSE ({$basePrice} - COALESCE(order_details.product_discount, 0)) END)";
        }

        if ($clauses === []) {
            return "(CASE WHEN {$basePrice} < 0 THEN 0 ELSE {$basePrice} END)";
        }

        return '(CASE ' . implode(' ', $clauses) . " ELSE (CASE WHEN {$basePrice} < 0 THEN 0 ELSE {$basePrice} END) END)";
    }

    private function otherIncomes(string $fromDate, string $toDate, array $filters): Builder
    {
        $hasPaymentTable = Schema::hasTable('other_income_payments');
        $paymentMethodExpr = $hasPaymentTable
            ? "(SELECT oip.payment_method FROM other_income_payments oip WHERE oip.other_income_id = other_incomes.id AND oip.deleted_at IS NULL AND oip.payment_method IS NOT NULL AND oip.payment_method <> '' ORDER BY oip.id ASC LIMIT 1)"
            : 'NULL';

        $query = DB::table('other_incomes')
            ->leftJoin('other_income_categories', 'other_income_categories.id', '=', 'other_incomes.category_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'other_incomes.supplier_id')
            ->leftJoin('shops', 'shops.id', '=', 'other_incomes.shop_id')
            ->whereNull('other_incomes.deleted_at')
            ->where('other_incomes.status', 1)
            ->whereNotNull('other_incomes.income_date');

        $this->dateRange($query, 'other_incomes.income_date', $fromDate, $toDate);
        $this->shopFilter($query, 'other_incomes.shop_id', $filters);
        $this->ownerFilter($query, 'other_incomes.created_by');
        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            if (!$hasPaymentTable) {
                $query->whereRaw('1 = 0');
            } else {
                $this->paymentMethodFilter($query, "COALESCE({$paymentMethodExpr}, '')", $filters);
            }
        }
        $this->searchFilter($query, $filters, [
            'other_incomes.title', 'other_incomes.reference_no', 'other_incomes.description',
            'other_income_categories.name', 'suppliers.name', 'shops.name', 'other_incomes.received_amount',
        ]);

        return $query->selectRaw(<<<SQL
            other_incomes.id as id,
            'other_income' as source_key,
            ? as source_label,
            DATE(other_incomes.income_date) as transaction_date,
            NULLIF(other_incomes.reference_no, '') as reference,
            COALESCE(NULLIF(other_incomes.title, ''), NULLIF(other_income_categories.name, ''), other_incomes.description) as description,
            other_incomes.shop_id as shop_id,
            shops.name as shop_name,
            {$paymentMethodExpr} as payment_method,
            NULL as expense_type,
            NULL as selling_price,
            NULL as product_cost,
            NULL as item_qty,
            COALESCE(other_incomes.received_amount, 0) as income_amount,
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
            NULL as selling_price,
            NULL as product_cost,
            NULL as item_qty,
            0 as income_amount,
            CASE WHEN LOWER(staff_expenses.type) = 'deduction' THEN -staff_expenses.amount ELSE staff_expenses.amount END as expense_amount
        SQL, [__('income_expense_report.source.staff_expense')]);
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
        $income = round((float) $row->income_amount, 2);
        $expense = round((float) $row->expense_amount, 2);
        $netAmount = round($income - $expense, 2);

        $description = $row->description ?: $row->source_label;
        if ($row->source_key === 'order_income' && $row->selling_price !== null && $row->product_cost !== null && $row->item_qty !== null) {
            $qtyFormatted = rtrim(rtrim(number_format((float) $row->item_qty, 2, '.', ''), '0'), '.');
            if ($qtyFormatted === '' || $qtyFormatted === '-0') {
                $qtyFormatted = '0';
            }
            $description = sprintf(
                '%s (%s × [$%s − $%s])',
                $description,
                $qtyFormatted,
                number_format((float) $row->selling_price, 2),
                number_format((float) $row->product_cost, 2)
            );
        }

        return [
            'index' => $index,
            'row_key' => $row->source_key . ':' . $row->id,
            'id' => (int) $row->id,
            'source_key' => $row->source_key,
            'source_label' => $row->source_label,
            'transaction_date' => $date?->format('Y-m-d'),
            'transaction_date_formatted' => $date?->format('d M Y') ?? '—',
            'reference' => $row->reference ?: ('#' . $row->id),
            'description' => $description,
            'shop_id' => $row->shop_id ? (int) $row->shop_id : null,
            'shop_name' => $row->shop_name ?: __('income_expense_report.filter.head_office'),
            'payment_method' => $row->payment_method ?: '—',
            'expense_type' => $row->expense_type,
            'expense_type_label' => $row->expense_type
                ? __('staff_expense.type.' . strtolower((string) $row->expense_type))
                : '—',
            'selling_price' => $row->selling_price !== null ? round((float) $row->selling_price, 2) : null,
            'product_cost' => $row->product_cost !== null ? round((float) $row->product_cost, 2) : null,
            'qty' => $row->item_qty !== null ? round((float) $row->item_qty, 2) : null,
            'income_amount' => $income,
            'expense_amount' => $expense,
            'net_amount' => $netAmount,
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
