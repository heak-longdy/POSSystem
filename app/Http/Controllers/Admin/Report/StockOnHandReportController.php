<?php

namespace App\Http\Controllers\Admin\Report;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Shop;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StockOnHandReportController extends Controller
{
    public const LOW_STOCK_THRESHOLD = 10;

    private string $routeName = 'report-stock-on-hand';

    public function __construct()
    {
        $this->middleware('permission:report-stock-on-hand-view', [
            'only' => ['index', 'report'],
        ]);
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $grouping = $filters['grouping'];
        $baseQuery = $this->baseQuery($filters);

        if ($grouping === 'by_product') {
            $groupedQuery = $this->byProductQuery(clone $baseQuery, $filters['stock_status']);
            $summary = $this->byProductSummary(clone $groupedQuery, clone $baseQuery, $filters['stock_status']);
            $rows = (clone $groupedQuery)->paginate(50)->withQueryString();
        } else {
            $rowQuery = $this->byShopQuery(clone $baseQuery, $filters['stock_status']);
            $summary = $this->byShopSummary(clone $rowQuery);
            $rows = (clone $rowQuery)->paginate(50)->withQueryString();
        }

        $rows->getCollection()->transform(fn ($row) => $this->formatRow($row, $grouping));

        return view('admin::pages.report.stockOnHand.index', [
            'routeName' => $this->routeName,
            'grouping' => $grouping,
            'filters' => $filters,
            'summary' => $summary,
            'rows' => $rows,
            'lowStockThreshold' => self::LOW_STOCK_THRESHOLD,
            'shops' => Shop::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'products' => Product::withTrashed()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function report(Request $request)
    {
        $filters = $this->filters($request);
        $grouping = $filters['grouping'];
        $baseQuery = $this->baseQuery($filters);

        if ($grouping === 'by_product') {
            $groupedQuery = $this->byProductQuery(clone $baseQuery, $filters['stock_status']);
            $summary = $this->byProductSummary(clone $groupedQuery, clone $baseQuery, $filters['stock_status']);
            $rows = (clone $groupedQuery)->get();
        } else {
            $rowQuery = $this->byShopQuery(clone $baseQuery, $filters['stock_status']);
            $summary = $this->byShopSummary(clone $rowQuery);
            $rows = (clone $rowQuery)->get();
        }

        $formattedRows = $rows->map(fn ($row) => $this->formatRow($row, $grouping))->values();

        return response()->json([
            'status' => 'success',
            'grouping' => $grouping,
            'filters' => $filters,
            'summary' => $summary,
            'rows' => $formattedRows,
        ]);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'grouping' => ['nullable', 'in:by_shop,by_product'],
            'shop_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'stock_status' => ['nullable', 'in:all,in_stock,low_stock,out_of_stock,negative'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        return [
            'grouping' => $validated['grouping'] ?? 'by_shop',
            'shop_id' => !empty($validated['shop_id']) ? (int) $validated['shop_id'] : null,
            'category_id' => !empty($validated['category_id']) ? (int) $validated['category_id'] : null,
            'product_id' => !empty($validated['product_id']) ? (int) $validated['product_id'] : null,
            'stock_status' => $validated['stock_status'] ?? 'all',
            'search' => trim($validated['search'] ?? ''),
        ];
    }

    private function baseQuery(array $filters)
    {
        $query = DB::table('stock_on_hands as soh')
            ->leftJoin('products as product', 'product.id', '=', 'soh.product_id')
            ->leftJoin('categories as category', 'category.id', '=', 'product.category_id')
            ->leftJoin('uoms as uom', 'uom.id', '=', 'product.uom_id')
            ->leftJoin('shops as shop', 'shop.id', '=', 'soh.shop_id');

        if ($this->hasSoftDeletesColumn('stock_on_hands')) {
            $query->whereNull('soh.deleted_at');
        }

        if (!empty($filters['shop_id'])) {
            $query->where('soh.shop_id', $filters['shop_id']);
        }
        if (!empty($filters['category_id'])) {
            $query->where('product.category_id', $filters['category_id']);
        }
        if (!empty($filters['product_id'])) {
            $query->where('soh.product_id', $filters['product_id']);
        }
        if ($filters['search'] !== '') {
            $term = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('product.name', 'like', $term)
                    ->orWhere('product.code', 'like', $term)
                    ->orWhere('category.name', 'like', $term)
                    ->orWhere('shop.name', 'like', $term);
            });
        }

        return $query;
    }

    private function byShopQuery($query, string $stockStatus)
    {
        $costExpr = $this->costExpression();
        $priceExpr = $this->effectivePriceExpression();
        $stockExpr = 'COALESCE(soh.current_stock, 0)';

        $this->applyStockStatusWhere($query, $stockExpr, $stockStatus);

        return $query->select([
            'soh.id',
            'soh.product_id',
            'soh.shop_id',
            'shop.name as shop_name',
            'product.code as product_code',
            'product.name as product_name',
            'category.name as category_name',
            'uom.name as uom_name',
            'soh.updated_at',
            'soh.created_at',
        ])
            ->selectRaw("{$stockExpr} as current_stock")
            ->selectRaw("{$costExpr} as unit_cost")
            ->selectRaw("{$priceExpr} as unit_price")
            ->selectRaw("({$stockExpr} * {$costExpr}) as total_cost")
            ->selectRaw("({$stockExpr} * {$priceExpr}) as total_amount")
            ->orderBy('product.name')
            ->orderBy('shop.name')
            ->orderBy('soh.id');
    }

    private function byProductQuery($query, string $stockStatus)
    {
        $costExpr = $this->costExpression();
        $priceExpr = $this->effectivePriceExpression();
        $stockExpr = 'COALESCE(soh.current_stock, 0)';
        $sumStockExpr = "COALESCE(SUM({$stockExpr}), 0)";

        $query->select([
            'soh.product_id',
            'product.code as product_code',
            'product.name as product_name',
            'category.name as category_name',
            'uom.name as uom_name',
        ])
            ->selectRaw('COUNT(DISTINCT soh.shop_id) as shop_count')
            ->selectRaw("{$sumStockExpr} as current_stock")
            ->selectRaw("{$costExpr} as unit_cost")
            ->selectRaw("COALESCE(SUM({$stockExpr} * {$costExpr}), 0) as total_cost")
            ->selectRaw("COALESCE(SUM({$stockExpr} * {$priceExpr}), 0) as total_amount")
            ->selectRaw('MAX(COALESCE(soh.updated_at, soh.created_at)) as updated_at');

        $groupBy = [
            'soh.product_id',
            'product.code',
            'product.name',
            'category.name',
            'uom.name',
        ];
        if ($this->hasCostColumn()) {
            $groupBy[] = 'product.cost';
        }

        $query->groupBy($groupBy);
        $this->applyStockStatusHaving($query, $sumStockExpr, $stockStatus);

        return $query->orderBy('product.name')->orderBy('soh.product_id');
    }

    private function byShopSummary($rowQuery): object
    {
        $threshold = self::LOW_STOCK_THRESHOLD;
        $agg = DB::query()
            ->fromSub($rowQuery, 'soh_rows')
            ->selectRaw('COUNT(*) as row_count')
            ->selectRaw('COUNT(DISTINCT product_id) as product_count')
            ->selectRaw('COUNT(DISTINCT shop_id) as shop_count')
            ->selectRaw('COALESCE(SUM(current_stock), 0) as total_stock')
            ->selectRaw('COALESCE(SUM(total_cost), 0) as total_cost')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount')
            ->selectRaw("COALESCE(SUM(CASE WHEN current_stock > 0 AND current_stock <= {$threshold} THEN 1 ELSE 0 END), 0) as low_stock_count")
            ->selectRaw('COALESCE(SUM(CASE WHEN current_stock <= 0 THEN 1 ELSE 0 END), 0) as out_of_stock_count')
            ->first();

        return $this->normalizeSummary($agg);
    }

    private function byProductSummary($groupedQuery, $baseQuery, string $stockStatus): object
    {
        $threshold = self::LOW_STOCK_THRESHOLD;
        $agg = DB::query()
            ->fromSub(clone $groupedQuery, 'soh_grouped')
            ->selectRaw('COUNT(*) as row_count')
            ->selectRaw('COUNT(*) as product_count')
            ->selectRaw('COALESCE(SUM(current_stock), 0) as total_stock')
            ->selectRaw('COALESCE(SUM(total_cost), 0) as total_cost')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount')
            ->selectRaw("COALESCE(SUM(CASE WHEN current_stock > 0 AND current_stock <= {$threshold} THEN 1 ELSE 0 END), 0) as low_stock_count")
            ->selectRaw('COALESCE(SUM(CASE WHEN current_stock <= 0 THEN 1 ELSE 0 END), 0) as out_of_stock_count')
            ->first();

        $shopCount = 0;
        if ((int) ($agg->product_count ?? 0) > 0) {
            if ($stockStatus === 'all') {
                $shopCount = (int) $baseQuery->distinct()->count('soh.shop_id');
            } else {
                $productIds = DB::query()->fromSub(clone $groupedQuery, 'matched_products')->pluck('product_id');
                $shopCount = $productIds->isNotEmpty()
                    ? (int) $baseQuery->whereIn('soh.product_id', $productIds)->distinct()->count('soh.shop_id')
                    : 0;
            }
        }

        $agg->shop_count = $shopCount;

        return $this->normalizeSummary($agg);
    }

    private function normalizeSummary(?object $agg): object
    {
        $totalCost = round((float) ($agg->total_cost ?? 0), 2);
        $totalAmount = round((float) ($agg->total_amount ?? 0), 2);
        $totalStock = round((float) ($agg->total_stock ?? 0), 2);

        return (object) [
            'row_count' => (int) ($agg->row_count ?? 0),
            'product_count' => (int) ($agg->product_count ?? 0),
            'shop_count' => (int) ($agg->shop_count ?? 0),
            'total_stock' => $totalStock,
            'formatted_total_stock' => OrderDetail::formatQuantity($totalStock),
            'total_cost' => $totalCost,
            'total_amount' => $totalAmount,
            'estimated_margin' => round($totalAmount - $totalCost, 2),
            'low_stock_count' => (int) ($agg->low_stock_count ?? 0),
            'out_of_stock_count' => (int) ($agg->out_of_stock_count ?? 0),
        ];
    }

    private function formatRow(object $row, string $grouping): object
    {
        $stock = (float) ($row->current_stock ?? 0);
        $unitCost = round((float) ($row->unit_cost ?? 0), 2);
        $totalCost = round((float) ($row->total_cost ?? 0), 2);
        $totalAmount = round((float) ($row->total_amount ?? 0), 2);
        $unitPrice = $grouping === 'by_shop'
            ? round((float) ($row->unit_price ?? 0), 2)
            : ($stock != 0.0 ? round($totalAmount / $stock, 2) : 0.0);
        $margin = round($totalAmount - $totalCost, 2);

        [$statusKey, $statusBadge] = $this->resolveStockStatus($stock);
        $updatedAt = $row->updated_at ?? ($row->created_at ?? null);

        return (object) [
            'id' => isset($row->id) ? (int) $row->id : (int) $row->product_id,
            'product_id' => (int) $row->product_id,
            'shop_id' => isset($row->shop_id) ? (int) $row->shop_id : null,
            'shop_name' => $row->shop_name ?? null,
            'shop_count' => isset($row->shop_count) ? (int) $row->shop_count : 1,
            'product_code' => $row->product_code ?: '—',
            'product_name' => $row->product_name ?: __('stock_on_hand_report.table.unknown_product', ['id' => $row->product_id]),
            'category_name' => $row->category_name ?: '—',
            'uom_name' => $row->uom_name ?: '—',
            'current_stock' => round($stock, 2),
            'formatted_current_stock' => OrderDetail::formatQuantity($stock),
            'unit_cost' => $unitCost,
            'unit_price' => $unitPrice,
            'total_cost' => $totalCost,
            'total_amount' => $totalAmount,
            'estimated_margin' => $margin,
            'stock_status' => $statusKey,
            'stock_status_label' => __('stock_on_hand_report.badges.' . $statusKey),
            'stock_status_badge' => $statusBadge,
            'updated_at_formatted' => $updatedAt ? Carbon::parse($updatedAt)->format('d M Y, h:i A') : '—',
        ];
    }

    private function resolveStockStatus(float $stock): array
    {
        if ($stock < 0) {
            return ['negative', 'pending'];
        }
        if ($stock == 0.0) {
            return ['out_of_stock', 'pending'];
        }
        if ($stock <= self::LOW_STOCK_THRESHOLD) {
            return ['low_stock', 'partial'];
        }

        return ['in_stock', 'paid'];
    }

    private function applyStockStatusWhere($query, string $expr, string $stockStatus): void
    {
        $threshold = self::LOW_STOCK_THRESHOLD;
        match ($stockStatus) {
            'in_stock' => $query->whereRaw("{$expr} > 0"),
            'low_stock' => $query->whereRaw("{$expr} > 0 AND {$expr} <= {$threshold}"),
            'out_of_stock' => $query->whereRaw("{$expr} <= 0"),
            'negative' => $query->whereRaw("{$expr} < 0"),
            default => null,
        };
    }

    private function applyStockStatusHaving($query, string $expr, string $stockStatus): void
    {
        $threshold = self::LOW_STOCK_THRESHOLD;
        match ($stockStatus) {
            'in_stock' => $query->havingRaw("{$expr} > 0"),
            'low_stock' => $query->havingRaw("{$expr} > 0 AND {$expr} <= {$threshold}"),
            'out_of_stock' => $query->havingRaw("{$expr} <= 0"),
            'negative' => $query->havingRaw("{$expr} < 0"),
            default => null,
        };
    }

    private function costExpression(): string
    {
        return $this->hasCostColumn() ? 'COALESCE(product.cost, 0)' : '0';
    }

    private function effectivePriceExpression(): string
    {
        $basePrice = $this->hasPriceColumn() ? 'COALESCE(product.price, 0)' : '0';
        if (!Schema::hasTable('shop_products')) {
            return $basePrice;
        }

        $deletedClause = $this->hasSoftDeletesColumn('shop_products') ? 'AND sp.deleted_at IS NULL' : '';

        return "COALESCE((SELECT sp.price FROM shop_products sp WHERE sp.shop_id = soh.shop_id AND sp.product_id = soh.product_id {$deletedClause} AND sp.price IS NOT NULL AND sp.price > 0 ORDER BY sp.id DESC LIMIT 1), {$basePrice})";
    }

    private function hasCostColumn(): bool
    {
        return Schema::hasColumn('products', 'cost');
    }

    private function hasPriceColumn(): bool
    {
        return Schema::hasColumn('products', 'price');
    }

    private function hasSoftDeletesColumn(string $table): bool
    {
        return Schema::hasColumn($table, 'deleted_at');
    }
}
