<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OrderBulkPrintService
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected ?OrderPricing $orderPricing = null
    ) {
        $this->orderPricing = $orderPricing ?? app(OrderPricing::class);
    }

    /**
     * Prepare orders data and context for bulk preview.
     *
     * @param array<int> $orderIds
     * @param string $documentType ('invoice' | 'delivery_slip' | 'delivery_slip_v1' | 'delivery_slip_v2' | 'consolidated' | 'consolidated_v2')
     * @param string $locale ('en' | 'km')
     * @return array
     */
    public function prepareForPreview(array $orderIds, string $documentType, string $locale): array
    {
        $maxOrders = (int) config('order_printing.max_orders', 100);
        $maxDetailRows = (int) config('order_printing.max_detail_rows', 2000);

        $distinctIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));

        if (empty($distinctIds)) {
            throw ValidationException::withMessages([
                'order_ids' => __('order_bulk_print.validation.no_orders_selected'),
            ]);
        }

        if (count($distinctIds) > $maxOrders) {
            throw ValidationException::withMessages([
                'order_ids' => __('order_bulk_print.validation.order_ids_max', ['max' => $maxOrders]),
            ]);
        }

        // Query orders with all required relations in descending ID order
        $orders = Order::forUser()->whereIn('id', $distinctIds)
            ->with([
                'customer',
                'shop',
                'createdBy',
                'barber',
                'orderDetails' => function ($detail) {
                    $detail->withTrashed()->with(['service', 'product.uom']);
                },
                'payments' => function ($payment) {
                    $payment->orderBy('id', 'asc')->with('createdBy');
                },
            ])
            ->orderBy('id', 'desc')
            ->get();

        // Ensure all requested IDs exist
        if ($orders->count() !== count($distinctIds)) {
            $foundIds = $orders->pluck('id')->all();
            $missingIds = array_diff($distinctIds, $foundIds);

            throw ValidationException::withMessages([
                'order_ids' => __('order_bulk_print.validation.some_orders_unavailable', [
                    'ids' => implode(', ', $missingIds),
                ]),
            ]);
        }

        // Count total detail rows across all orders
        $totalDetailRows = (int) $orders->sum(function (Order $order) {
            return $order->orderDetails->count();
        });

        if ($totalDetailRows > $maxDetailRows) {
            throw ValidationException::withMessages([
                'order_ids' => __('order_bulk_print.validation.detail_rows_exceeded', [
                    'total' => $totalDetailRows,
                    'max' => $maxDetailRows,
                ]),
            ]);
        }

        // Calculate previous balances for invoice and delivery slip
        $previousBalances = in_array($documentType, ['invoice', 'delivery_slip', 'delivery_slip_v1', 'delivery_slip_v2'])
            ? $this->invoiceService->previousBalanceForMany($orders)
            : [];

        // Build isolated per-order render context for invoice/delivery_slip
        $isConsolidatedType = in_array($documentType, ['consolidated', 'consolidated_v2'], true);
        $items = [];
        if (!$isConsolidatedType) {
            foreach ($orders as $order) {
                $cName = $order->customer?->name ?: ($order->customer?->phone ?: __('order.walk_in_customer', [], $locale));
                $cPhone = $order->customer?->phone ?: 'N/A';
                $cAddress = $order->customer?->address ?: ($order->shop?->address ?: 'N/A');

                $items[] = [
                    'order' => $order,
                    'printLocale' => $locale,
                    'invoicePreviousBalance' => (float) ($previousBalances[$order->id] ?? 0.0),
                    'customerName' => $cName ?: 'N/A',
                    'customerPhone' => $cPhone,
                    'customerAddress' => $cAddress,
                    'printAreaId' => 'bulk_print_' . $documentType . '_' . $order->id . '_' . $locale,
                ];
            }
        }

        // Build consolidated products grouping and metadata
        $consolidatedProducts = [];
        $overallQuantity = 0;
        $overallAmount = 0.0;
        $totalProducts = 0;

        if ($isConsolidatedType) {
            $groupByCustomer = $documentType === 'consolidated_v2';
            $productMap = [];
            $distinctProductIds = [];

            foreach ($orders as $order) {
                $customerId = $order->customer_id ? (int) $order->customer_id : 0;
                $customerName = $groupByCustomer
                    ? (($order->customer?->name ?: ($order->customer?->phone ?: __('order.walk_in_customer', [], $locale))) ?: 'N/A')
                    : '';

                foreach ($order->orderDetails as $detail) {
                    if ($detail->deleted_at !== null) {
                        continue;
                    }

                    $isProduct = $detail->type === 'product' || ($detail->product_id && $detail->type !== 'service');
                    if (!$isProduct || !$detail->product_id) {
                        continue;
                    }

                    $isBonus = (bool) ($detail->is_bonus ?? false);
                    $qty = $isBonus ? (float) ($detail->qty ?: 0) : (int) ($detail->qty ?: 0);
                    if ($qty <= 0) {
                        continue;
                    }

                    $productId = (int) $detail->product_id;
                    $distinctProductIds[$productId] = true;
                    $groupKey = $groupByCustomer ? $customerId : $productId;

                    if (!isset($productMap[$groupKey])) {
                        if ($groupByCustomer) {
                            $productMap[$groupKey] = [
                                'customer_id' => $customerId,
                                'customer_name' => (string) $customerName,
                                'total_qty' => 0,
                                'total_amount' => 0.0,
                                'order_ids' => [],
                            ];
                        } else {
                            $meta = $this->extractProductMetadata($detail, $locale);
                            $productMap[$groupKey] = [
                                'product_id' => $productId,
                                'product_code' => $meta['product_code'],
                                'product_name' => $meta['product_name'],
                                'uom_name' => $meta['uom_name'],
                                'total_qty' => 0,
                                'subunits' => 0,
                                'order_ids' => [],
                            ];
                        }
                    }

                    $productMap[$groupKey]['total_qty'] += $qty;
                    $productMap[$groupKey]['order_ids'][] = $order->id;
                    $overallQuantity += $qty;

                    if ($groupByCustomer) {
                        $line = $this->orderPricing->line($detail);
                        $lineAmount = (float) ($line['total'] ?? 0.0);
                        $productMap[$groupKey]['total_amount'] = round($productMap[$groupKey]['total_amount'] + $lineAmount, 2);
                        $overallAmount = round($overallAmount + $lineAmount, 2);
                    }
                }
            }

            foreach ($productMap as &$row) {
                $row['order_ids'] = array_values(array_unique($row['order_ids']));
                $row['orders_count'] = count($row['order_ids']);
            }
            unset($row);

            $consolidatedProducts = array_values($productMap);
            $totalProducts = count($distinctProductIds);

            usort($consolidatedProducts, function ($a, $b) use ($groupByCustomer) {
                if ($groupByCustomer) {
                    $cmp = strnatcasecmp($a['customer_name'], $b['customer_name']);
                    if ($cmp !== 0) return $cmp;
                    return $a['customer_id'] <=> $b['customer_id'];
                }

                $cmp = strnatcasecmp($a['product_code'], $b['product_code']);
                if ($cmp !== 0) return $cmp;
                $cmp = strnatcasecmp($a['product_name'], $b['product_name']);
                if ($cmp !== 0) return $cmp;
                return $a['product_id'] <=> $b['product_id'];
            });
        }

        $shopNames = $orders->pluck('shop.name')->filter()->unique()->values();
        $delLocation = $shopNames->isNotEmpty() ? $shopNames->implode(', ') : 'N/A';

        $deliveryDates = $orders->pluck('delivery_date')->filter()->unique()->values();
        if ($deliveryDates->isNotEmpty()) {
            $delDate = \Carbon\Carbon::parse($deliveryDates->first())->format('d/m/Y');
        } else {
            $orderDates = $orders->pluck('order_date')->filter()->unique()->values();
            $delDate = $orderDates->isNotEmpty()
                ? \Carbon\Carbon::parse($orderDates->first())->addDays(2)->format('d/m/Y')
                : 'N/A';
        }

        $drivers = $orders->pluck('barber.name')->filter()->unique()->values();
        $driverName = $drivers->isNotEmpty() ? $drivers->implode(', ') : 'N/A';
        $documentNo = sprintf('LOD-%s-%03d', date('ymd'), $orders->count());
        $stopsCount = $orders->count();

        return [
            'documentType' => $documentType,
            'locale' => $locale,
            'orders' => $orders,
            'items' => $items,
            'totalCount' => $orders->count(),
            'totalDetailRows' => $totalDetailRows,
            'consolidatedProducts' => $consolidatedProducts,
            'overallQuantity' => $overallQuantity,
            'overallAmount' => $overallAmount,
            'totalProducts' => $totalProducts,
            'delLocation' => $delLocation,
            'delDate' => $delDate,
            'driverName' => $driverName,
            'stopsCount' => $stopsCount,
            'documentNo' => $documentNo,
            'reportDate' => now()->format('m/d/y'),
            'reportTime' => now()->format('g:iA'),
        ];
    }

    /**
     * Extract localized product code, name, and UOM label for consolidated reports.
     */
    protected function extractProductMetadata($detail, string $locale): array
    {
        $product = $detail->product;
        $productId = (int) $detail->product_id;

        $productName = $this->resolveLocalizedText($product?->name, $locale);
        $uomName = $this->resolveLocalizedText($product?->uom?->name, $locale);
        $productCode = $product?->code ?: ($product?->barcode ?: ($productId ? sprintf('%04d', $productId) : 'N/A'));

        return [
            'product_code' => (string) $productCode,
            'product_name' => $productName,
            'uom_name' => $uomName,
        ];
    }

    protected function resolveLocalizedText(?string $raw, string $locale, string $default = 'N/A'): string
    {
        if ($raw === null || $raw === '') {
            return $default;
        }

        if (str_starts_with(trim($raw), '{')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $resolved = $decoded[$locale] ?? ($decoded['km'] ?? ($decoded['en'] ?? $raw));
                return $resolved ?: $default;
            }
        }

        return $raw ?: $default;
    }
}
