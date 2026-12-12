<?php

namespace App\Http\Controllers\Admin\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Report\StoreConsolidatedProductIncomePaymentRequest;
use App\Models\Category;
use App\Models\ConsolidatedProductIncomePayment;
use App\Models\ConsolidatedProductIncomeSettlement;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Shop;
use App\Models\Supplier;
use App\Services\ConsolidatedProductIncomePaymentService;
use App\Services\OrderPricing;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ConsolidatedProductQuantityReportController extends Controller
{
    private $routeName = 'report-consolidated-product-quantity';

    public function __construct(
        protected ConsolidatedProductIncomePaymentService $paymentService
    ) {
        $this->middleware('permission:report-consolidated-product-quantity-view');
        $this->middleware('permission:report-consolidated-product-quantity-payment')
            ->only(['storePayment', 'deletePayment']);
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        [$query, $amounts, $authoritativeIncomeCents, $summarySettlement] = $this->prepareReportQuery($filters);
        $rows = $this->groupedQuery(clone $query)->paginate(50)->withQueryString();
        $rows->getCollection()->each(function ($row) use ($amounts) {
            $row->total_amount = ($amounts['sales'][$row->product_id] ?? 0) / 100;
            $row->total_income_amount = ($amounts['income'][$row->product_id] ?? 0) / 100;
        });
        $this->paymentService->attachSettlementMetrics(
            $rows->getCollection(),
            $filters['from_date'],
            $filters['to_date'],
            !empty($filters['shop_id']) ? (int) $filters['shop_id'] : null,
            $authoritativeIncomeCents
        );

        $summary = $this->summary(clone $query);
        $summary->total_amount = array_sum($amounts['sales']) / 100;
        $summary->total_income_amount = array_sum($amounts['income']) / 100;
        $summary->total_paid_amount = $summarySettlement['total_paid_amount'];
        $summary->outstanding_balance = $summarySettlement['outstanding_balance'];

        return view('admin::pages.report.consolidatedProductQuantity.index', [
            'routeName'  => $this->routeName,
            'filters'    => $filters,
            'summary'    => $summary,
            'rows'       => $rows,
            'shops'      => Shop::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'products'   => Product::withTrashed()->orderBy('name')->get(['id', 'name', 'code']),
            'suppliers'  => Schema::hasTable('suppliers') ? Supplier::where('status', 1)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function report(Request $request)
    {
        $filters = $this->filters($request);
        [$query, $amounts, $authoritativeIncomeCents, $summarySettlement] = $this->prepareReportQuery($filters);
        $rows = $this->groupedQuery(clone $query)->get()->each(function ($row) use ($amounts) {
            $row->total_amount = ($amounts['sales'][$row->product_id] ?? 0) / 100;
            $row->total_income_amount = ($amounts['income'][$row->product_id] ?? 0) / 100;
        });
        $this->paymentService->attachSettlementMetrics(
            $rows,
            $filters['from_date'],
            $filters['to_date'],
            !empty($filters['shop_id']) ? (int) $filters['shop_id'] : null,
            $authoritativeIncomeCents
        );

        $summary = $this->summary(clone $query);
        $summary->total_amount = array_sum($amounts['sales']) / 100;
        $summary->total_income_amount = array_sum($amounts['income']) / 100;
        $summary->total_paid_amount = $summarySettlement['total_paid_amount'];
        $summary->outstanding_balance = $summarySettlement['outstanding_balance'];

        return response()->json([
            'grouping' => 'product',
            'filters' => $filters,
            'summary' => $summary,
            'rows' => $rows,
        ]);
    }

    public function details(Request $request)
    {
        $filters = $this->filters($request);
        $costSelect = $this->hasCostColumn() ? 'product.cost as product_cost' : DB::raw('0 as product_cost');
        $rows = $this->filteredQuery($filters)
            ->join('orders as source_order', 'source_order.id', '=', 'detail.order_id')
            ->leftJoin('shops as shop', 'shop.id', '=', 'orders.shop_id')
            ->select('detail.*', 'orders.invoice_number', 'source_order.order_date', 'shop.name as shop_name',
                'product.code as product_code', 'product.name as product_name', $costSelect,
                'category.name as category_name', 'uom.name as uom_name')
            ->orderByDesc('source_order.order_date')->orderByDesc('detail.order_id')->orderBy('detail.id')
            ->paginate(50)->appends($filters);

        $pricing = app(OrderPricing::class);
        $rows->getCollection()->each(function ($row) use ($pricing) {
            $detail = (new OrderDetail())->setRawAttributes((array) $row);
            $row->is_bonus = (bool) ($row->is_bonus ?? false);
            $row->quantity = $row->is_bonus ? (float) ($detail->qty ?? 0) : (int) ($detail->qty ?? 1);
            $row->effective_unit_price = $row->is_bonus
                ? 0.0
                : ($detail->pricing_method === OrderPricing::AUTOMATIC
                    ? (float) $detail->unit_price : $pricing->legacyUnitPrice($detail));
            $row->total_amount = $this->lineAmountCents($detail, $pricing) / 100;
            $cost = (float) ($row->product_cost ?? 0);
            $price = (float) ($detail->price ?? 0);
            $row->cost_price = $cost;
            $row->total_income_amount = round(($price - $cost) * $row->quantity, 2);
            $row->order_date_formatted = $row->order_date ? Carbon::parse($row->order_date)->format('Y-m-d H:i') : '—';
        });

        return response()->json([
            'status' => 'success',
            'filters' => $filters,
            'rows' => $rows,
        ]);
    }

    public function storePayment(StoreConsolidatedProductIncomePaymentRequest $request)
    {
        try {
            $receiptFile = $request->hasFile('receipt') ? $request->file('receipt') : null;
            $result = $this->paymentService->recordPayment($request->validated(), $receiptFile);

            return response()->json([
                'status'     => 'success',
                'message'    => __('consolidated_product_quantity.payment.success'),
                'idempotent' => $result['idempotent'],
                'payment'    => $result['payment'],
                'settlement' => $result['settlement'],
            ]);
        } catch (ConflictHttpException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 409);
        } catch (ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors'  => $e->errors(),
            ], 422);
        }
    }

    public function paymentHistory(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'from_date'  => ['required', 'date_format:Y-m-d'],
            'to_date'    => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'shop_id'    => ['nullable', 'integer', 'min:1'],
        ]);

        $history = $this->paymentService->getPaymentHistory(
            (int) $validated['product_id'],
            $validated['from_date'],
            $validated['to_date'],
            !empty($validated['shop_id']) ? (int) $validated['shop_id'] : null
        );

        return response()->json([
            'status'     => 'success',
            'settlement' => $history['settlement'],
            'payments'   => $history['payments'],
        ]);
    }

    public function deletePayment(Request $request, int $paymentId)
    {
        $payment = ConsolidatedProductIncomePayment::findOrFail($paymentId);
        $settlement = $this->paymentService->deletePayment($payment);

        return response()->json([
            'status'     => 'success',
            'message'    => __('consolidated_product_quantity.payment.deleted'),
            'settlement' => $settlement,
        ]);
    }

    private function prepareReportQuery(array $filters): array
    {
        $query = $this->filteredQuery($filters);
        $amounts = $this->totalAmounts(clone $query);
        $shopId = !empty($filters['shop_id']) ? (int) $filters['shop_id'] : null;

        $authoritativeIncomeCents = $filters['search'] !== ''
            ? $this->paymentService->authoritativeIncomeCentsByProduct(
                $filters['from_date'],
                $filters['to_date'],
                $shopId,
                !empty($filters['category_id']) ? (int) $filters['category_id'] : null,
                !empty($filters['product_id']) ? (int) $filters['product_id'] : null
            )
            : $amounts['income'];

        $allProductStubs = [];
        foreach (array_keys($amounts['income']) as $productId) {
            $allProductStubs[] = (object) [
                'product_id'          => (int) $productId,
                'total_income_amount' => ($amounts['income'][$productId] ?? 0) / 100,
            ];
        }

        $summarySettlement = $this->paymentService->attachSettlementMetrics(
            $allProductStubs,
            $filters['from_date'],
            $filters['to_date'],
            $shopId,
            $authoritativeIncomeCents
        );

        $statusFilter = $filters['payment_status'] ?? '';
        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $matchingIds = [];
            $filteredSales = [];
            $filteredIncome = [];
            $filteredPaidCents = 0;
            $filteredOutstandingCents = 0;

            foreach ($allProductStubs as $stub) {
                if ($stub->payment_status === $statusFilter) {
                    $pid = $stub->product_id;
                    $matchingIds[] = $pid;
                    $filteredSales[$pid] = $amounts['sales'][$pid] ?? 0;
                    $filteredIncome[$pid] = $amounts['income'][$pid] ?? 0;
                    $filteredPaidCents += (int) round($stub->total_paid_amount * 100);
                    $filteredOutstandingCents += (int) round($stub->outstanding_balance * 100);
                }
            }

            if (empty($matchingIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('detail.product_id', $matchingIds);
            }

            $amounts = ['sales' => $filteredSales, 'income' => $filteredIncome];
            $summarySettlement = [
                'total_paid_amount'   => $filteredPaidCents / 100,
                'outstanding_balance' => $filteredOutstandingCents / 100,
            ];
        }

        return [$query, $amounts, $authoritativeIncomeCents, $summarySettlement];
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
            'shop_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'payment_status' => ['nullable', 'in:all,unpaid,partial,paid'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        // Match the Sales report's default and partially supplied date ranges.
        $now = Carbon::now();
        $hasDates = !empty($filters['from_date']) || !empty($filters['to_date']);
        $filters['from_date'] = $filters['from_date'] ?? ($hasDates ? $now->copy()->startOfMonth() : $now)->format('Y-m-d');
        $filters['to_date'] = $filters['to_date'] ?? ($hasDates ? $now->copy()->endOfMonth() : $now)->format('Y-m-d');
        $filters['payment_status'] = $filters['payment_status'] ?? '';
        if ($filters['payment_status'] === 'all') {
            $filters['payment_status'] = '';
        }
        $filters['search'] = trim($filters['search'] ?? '');
        Validator::make($filters, ['to_date' => 'after_or_equal:from_date'])->validate();

        return $filters;
    }

    private function filteredQuery(array $filters)
    {
        $orders = Order::forUser()->select('orders.id', 'orders.shop_id', 'orders.invoice_number')
            ->where('orders.order_date', '>=', Carbon::parse($filters['from_date'])->startOfDay())
            ->where('orders.order_date', '<', Carbon::parse($filters['to_date'])->addDay()->startOfDay())
            ->where(function ($query) {
                $query->whereNull('orders.payment_status')
                    ->orWhereNotIn(DB::raw('LOWER(orders.payment_status)'), ['cancel', 'cancelled', 'canceled']);
            });
        if (!empty($filters['shop_id'])) {
            $orders->where('orders.shop_id', $filters['shop_id']);
        }

        // Aggregate order lines directly: payment joins would multiply quantities.
        // Keep historical product labels even when a product has been archived.
        $query = DB::table('order_details as detail')
            ->joinSub($orders, 'orders', 'orders.id', '=', 'detail.order_id')
            ->leftJoin('products as product', 'product.id', '=', 'detail.product_id')
            ->leftJoin('categories as category', 'category.id', '=', 'product.category_id')
            ->leftJoin('uoms as uom', 'uom.id', '=', 'product.uom_id')
            ->whereNull('detail.deleted_at')
            ->whereNotNull('detail.product_id')
            ->where(function ($query) {
                $query->where('detail.type', 'product')->orWhere(function ($legacy) {
                    $legacy->whereNull('detail.type')->whereNull('detail.service_id');
                });
            });
        foreach (['category_id' => 'product.category_id', 'product_id' => 'detail.product_id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if ($filters['search'] !== '') {
            $query->where(function ($query) use ($filters) {
                $term = '%' . $filters['search'] . '%';
                $query->where('product.name', 'like', $term)
                    ->orWhere('product.code', 'like', $term)
                    ->orWhere('orders.invoice_number', 'like', $term);
            });
        }

        return $query;
    }

    private function groupedQuery($query)
    {
        return $query->select('detail.product_id', 'product.code as product_code', 'product.name as product_name',
            'category.name as category_name', 'uom.name as uom_name')
            ->selectRaw('COUNT(DISTINCT detail.order_id) as order_count, SUM(COALESCE(detail.qty, 1)) as total_quantity')
            ->groupBy('detail.product_id', 'product.code', 'product.name', 'category.name', 'uom.name')
            ->orderByDesc('total_quantity')->orderBy('product.name')->orderBy('detail.product_id');
    }

    private function summary($query): object
    {
        return $query->selectRaw('COUNT(DISTINCT detail.product_id) as product_count,
            COUNT(DISTINCT detail.order_id) as order_count, COUNT(DISTINCT orders.shop_id) as shop_count,
            COALESCE(SUM(COALESCE(detail.qty, 1)), 0) as total_quantity')->first();
    }

    private function totalAmounts($query): array
    {
        $pricing = app(OrderPricing::class);
        $sales = [];
        $income = [];
        $costSelect = $this->hasCostColumn() ? 'product.cost as product_cost' : DB::raw('0 as product_cost');

        foreach ($query->select('detail.*', $costSelect)->cursor() as $line) {
            $detail = (new OrderDetail())->setRawAttributes((array) $line);
            $qty = (int) ($detail->qty ?? 1);
            $salesCents = $this->lineAmountCents($detail, $pricing);
            $cost = (float) ($line->product_cost ?? 0);
            $price = (float) ($detail->price ?? 0);
            $incomeCents = (int) round(($price - $cost) * $qty * 100);

            $productId = $detail->product_id;
            $sales[$productId] = ($sales[$productId] ?? 0) + $salesCents;
            $income[$productId] = ($income[$productId] ?? 0) + $incomeCents;
        }

        return [
            'sales' => $sales,
            // Round after consolidating quantities so fractional cents are not rounded per order line.
            'income' => $income,
        ];
    }

    private function hasCostColumn(): bool
    {
        static $hasCost = null;
        if ($hasCost === null) {
            $hasCost = Schema::hasColumn('products', 'cost');
        }
        return $hasCost;
    }

    private function lineAmountCents(OrderDetail $detail, OrderPricing $pricing): int
    {
        if (!empty($detail->is_bonus)) {
            return 0;
        }

        // Preserve the report's quantity rules, including zero and legacy null qty.
        $qty = (int) ($detail->qty ?? 1);
        if ($detail->pricing_method === OrderPricing::AUTOMATIC) {
            return $pricing->usdCents($detail->price) * $qty;
        }

        // Use the same PHP rounding as OrderPricing::line for fractional-cent discounts.
        return (int) round(round($pricing->legacyUnitPrice($detail) * $qty, 2) * 100);
    }
}
