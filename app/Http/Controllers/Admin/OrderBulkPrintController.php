<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Traits\BuildsOrderListingQuery;
use App\Http\Requests\Admin\OrderBulkPrintRequest;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\OrderBulkPrintService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class OrderBulkPrintController extends Controller
{
    use BuildsOrderListingQuery;

    public function __construct(
        protected OrderBulkPrintService $bulkPrintService
    ) {}

    /**
     * Display the Order Bulk Printing listing page with filters and selectable orders.
     */
    public function index(Request $req): View
    {
        $status = $this->normalizeOrderStatusTab($req->status ?? 'all') ?? 'all';
        $paymentStatus = $this->orderPaymentStatusForTab($status)
            ?: $this->normalizePaymentStatus($req->payment_status);

        $query = $this->buildOrderListingQuery($req, $status);

        $orders = $query->with([
                'shop',
                'customer',
                'createdBy',
                'orderDetails' => function ($detail) {
                    $detail->withTrashed()->with(['service', 'product']);
                },
            ])
            ->orderBy('id', 'desc')
            ->paginate(50)
            ->appends($req->query());

        // Decorate orders for display
        foreach ($orders as $order) {
            $order->display_invoice_number = $order->invoice_number ?: sprintf('%05d', $order->id);
            $order->display_date = $order->order_date ? Carbon::parse($order->order_date)->format('Y-m-d') : '---';
            $order->display_shop_name = $order->shop?->name ?: '---';
            $order->display_customer_name = $order->customer?->name ?: ($order->customer?->phone ?: __('order.walk_in_customer'));
            $order->display_created_by = $order->createdBy?->name ?: '---';
            $order->display_total_price = '$' . number_format((float) ($order->total_price ?? 0), 2);
            $order->display_payment_status = $order->payment_status ?: 'Pending';
            $order->display_payment_status_label = $this->orderStatusLabel($order);
        }

        $shops = Shop::where('status', 1)->orderBy('name')->get();
        $authUser = auth()->user();
        $creators = User::query()
            ->when($authUser && $authUser->hasOwnDataAccessOnly(), function ($query) use ($authUser) {
                $query->where('id', $authUser->id);
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin::pages.order-bulk-print.index', [
            'orders' => $orders,
            'shops' => $shops,
            'creators' => $creators,
            'selectedShop' => $req->shop_id ? Shop::find($req->shop_id) : null,
            'status' => $status,
            'paymentStatus' => $paymentStatus,
            'fromDate' => $req->from_date ?: '',
            'toDate' => $req->to_date ?: '',
            'search' => $req->search ?: '',
            'maxOrders' => (int) config('order_printing.max_orders', 100),
            'maxDetailRows' => (int) config('order_printing.max_detail_rows', 2000),
        ]);
    }

    /**
     * Fetch all matching order IDs for the "Select All Matching" action.
     */
    public function selection(Request $req): JsonResponse
    {
        $maxOrders = (int) config('order_printing.max_orders', 100);
        $status = $this->normalizeOrderStatusTab($req->status ?? 'all') ?? 'all';

        $query = $this->buildOrderListingQuery($req, $status);
        $totalCount = $query->count();

        if ($totalCount > $maxOrders) {
            return response()->json([
                'success' => false,
                'over_limit' => true,
                'total_count' => $totalCount,
                'limit' => $maxOrders,
                'message' => __('order_bulk_print.validation.matching_limit_exceeded', [
                    'total' => $totalCount,
                    'max' => $maxOrders,
                ]),
            ], 422);
        }

        $ids = $query->orderBy('id', 'desc')->pluck('id')->all();

        $logoIds = [];
        if (\Illuminate\Support\Facades\Schema::hasColumn('shops', 'image')) {
            $logoIds = (clone $query)
                ->whereHas('shop', function ($q) {
                    $q->whereNotNull('image')->where('image', '!=', '');
                })
                ->orderBy('id', 'desc')
                ->pluck('id')
                ->all();
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('shops', 'image_url')) {
            $logoIds = (clone $query)
                ->whereHas('shop', function ($q) {
                    $q->whereNotNull('image_url')->where('image_url', '!=', '');
                })
                ->orderBy('id', 'desc')
                ->pluck('id')
                ->all();
        }

        return response()->json([
            'success' => true,
            'ids' => $ids,
            'logo_ids' => $logoIds,
            'count' => count($ids),
            'over_limit' => false,
        ]);
    }

    /**
     * Render the combined print preview page in a standalone view.
     */
    public function preview(OrderBulkPrintRequest $req): View
    {
        try {
            $data = $this->bulkPrintService->prepareForPreview(
                $req->order_ids,
                $req->document_type,
                $req->print_locale
            );

            $data['hasExplicitShowLogo'] = $req->has('show_logo');
            $data['initialShowLogo'] = $req->has('show_logo') ? $req->boolean('show_logo') : true;

            return view('admin::pages.order-bulk-print.preview', $data);
        } catch (ValidationException $e) {
            return view('admin::pages.order-bulk-print.preview', [
                'error' => $e->validator->errors()->first(),
                'documentType' => $req->document_type ?? 'invoice',
                'locale' => $req->print_locale ?? 'en',
                'orders' => collect(),
                'items' => [],
                'totalCount' => 0,
                'totalDetailRows' => 0,
            ]);
        }
    }

    /**
     * Localized status label for display in the order bulk printing list.
     */
    protected function orderStatusLabel(Order $order): string
    {
        if (method_exists($order, 'isTransferred') && $order->isTransferred()) {
            return __('order_bulk_print.status.paid_through_transfer');
        }

        $rawStatus = strtolower((string) ($order->payment_status ?: 'pending'));

        return match ($rawStatus) {
            'paid' => __('order_bulk_print.status.paid'),
            'partial' => __('order_bulk_print.status.partial'),
            'cancel', 'rejected' => __('order_bulk_print.status.rejected'),
            default => __('order_bulk_print.status.pending'),
        };
    }
}
