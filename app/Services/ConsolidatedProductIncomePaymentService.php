<?php

namespace App\Services;

use App\Models\ConsolidatedProductIncomePayment;
use App\Models\ConsolidatedProductIncomeSettlement;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OtherIncome;
use App\Models\OtherIncomeCategory;
use App\Models\OtherIncomePayment;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\UploadFile;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ConsolidatedProductIncomePaymentService
{
    public const ALLOWED_METHODS = [
        'Cash',
        'Bank Transfer',
        'ABA Pay',
        'Cheque',
        'Credit Note',
        'Other',
    ];

    public function __construct(
        protected OtherIncomeService $otherIncomeService
    ) {}

    public function tablesReady(): bool
    {
        return Schema::hasTable('consolidated_product_income_settlements')
            && Schema::hasTable('consolidated_product_income_payments');
    }

    /**
     * Attach settlement payment totals and statuses to consolidated product rows.
     */
    public function attachSettlementMetrics(
        iterable $rows,
        string $fromDate,
        string $toDate,
        ?int $shopId,
        array $authoritativeIncomeCents = []
    ): array {
        $productIds = [];
        foreach ($rows as $row) {
            if (!empty($row->product_id)) {
                $productIds[] = (int) $row->product_id;
            }
        }
        $productIds = array_values(array_unique($productIds));

        $settlementsByProduct = collect();
        $overlapsByProduct = collect();
        $paidBySettlement = collect();
        if (!empty($productIds) && $this->tablesReady()) {
            $scopeKeys = array_map(
                fn (int $pid) => ConsolidatedProductIncomeSettlement::buildScopeKey($pid, $shopId, $fromDate, $toDate),
                $productIds
            );

            $settlementsByProduct = ConsolidatedProductIncomeSettlement::query()
                ->whereIn('active_scope_key', $scopeKeys)
                ->get()
                ->keyBy('product_id');

            $overlapSettlements = ConsolidatedProductIncomeSettlement::query()
                ->with('shop')
                ->whereIn('product_id', $productIds)
                ->whereDate('period_start', '<=', $toDate)
                ->whereDate('period_end', '>=', $fromDate)
                ->whereHas('payments', fn ($payments) => $payments->where('amount', '>', 0))
                ->when($shopId, fn ($query) => $query->whereIn('shop_scope_id', [0, $shopId]))
                ->orderBy('period_start')
                ->orderBy('id')
                ->get()
                ->filter(function ($settlement) use ($shopId, $fromDate, $toDate) {
                    $currentScopeKey = ConsolidatedProductIncomeSettlement::buildScopeKey(
                        (int) $settlement->product_id,
                        $shopId,
                        $fromDate,
                        $toDate
                    );

                    return $settlement->active_scope_key !== $currentScopeKey;
                })
                ->values();
            $overlapsByProduct = $overlapSettlements->groupBy('product_id');

            $settlementIds = $settlementsByProduct->pluck('id')
                ->merge($overlapSettlements->pluck('id'))
                ->unique()
                ->values()
                ->all();
            if (!empty($settlementIds)) {
                $paidBySettlement = ConsolidatedProductIncomePayment::query()
                    ->whereIn('settlement_id', $settlementIds)
                    ->select('settlement_id')
                    ->selectRaw('SUM(amount) as active_paid_amount')
                    ->groupBy('settlement_id')
                    ->pluck('active_paid_amount', 'settlement_id');
            }
        }

        $totalPaidCents = 0;
        $totalOutstandingCents = 0;

        foreach ($rows as $row) {
            $productId = (int) ($row->product_id ?? 0);
            $expectedCents = array_key_exists($productId, $authoritativeIncomeCents)
                ? max(0, (int) $authoritativeIncomeCents[$productId])
                : max(0, (int) round(((float) ($row->total_income_amount ?? 0)) * 100));

            $settlement = $settlementsByProduct->get($productId);
            $paidCents = $settlement
                ? max(0, (int) round(((float) $paidBySettlement->get($settlement->id, 0)) * 100))
                : 0;
            $outstandingCents = max(0, $expectedCents - $paidCents);
            $overpaidCents = max(0, $paidCents - $expectedCents);

            $row->settlement_id = $settlement?->id;
            $row->total_paid_amount = $paidCents / 100;
            $row->outstanding_balance = $outstandingCents / 100;
            $row->overpaid_amount = $overpaidCents / 100;
            $row->payment_status = ConsolidatedProductIncomeSettlement::resolvePaymentStatus($expectedCents, $paidCents);

            $overlap = $overlapsByProduct->get($productId)?->first();
            $row->overlapping_settlement = $overlap ? [
                'from_date' => Carbon::parse($overlap->period_start)->format('Y-m-d'),
                'to_date' => Carbon::parse($overlap->period_end)->format('Y-m-d'),
                'shop_id' => $overlap->shop_id,
                'shop_name' => $overlap->shop?->name ?: ($overlap->shop_id ? '#' . $overlap->shop_id : __('consolidated_product_quantity.all_shops')),
                'paid_amount' => (int) round(((float) $paidBySettlement->get($overlap->id, 0)) * 100) / 100,
            ] : null;

            $totalPaidCents += $paidCents;
            $totalOutstandingCents += $outstandingCents;
        }

        return [
            'total_paid_amount'   => $totalPaidCents / 100,
            'outstanding_balance' => $totalOutstandingCents / 100,
        ];
    }

    /**
     * Compute authoritative period income in cents for each product (excluding keyword search filters).
     *
     * @return array<int, int>
     */
    public function authoritativeIncomeCentsByProduct(
        string $fromDate,
        string $toDate,
        ?int $shopId = null,
        ?int $categoryId = null,
        ?int $productId = null
    ): array {
        $orders = Order::forUser()
            ->select('orders.id')
            ->where('orders.order_date', '>=', Carbon::parse($fromDate)->startOfDay())
            ->where('orders.order_date', '<', Carbon::parse($toDate)->addDay()->startOfDay())
            ->where(function ($query) {
                $query->whereNull('orders.payment_status')
                    ->orWhereNotIn(DB::raw('LOWER(orders.payment_status)'), ['cancel', 'cancelled', 'canceled']);
            });

        if ($shopId) {
            $orders->where('orders.shop_id', $shopId);
        }

        $hasCost = Schema::hasColumn('products', 'cost');
        $costSelect = $hasCost ? 'product.cost as product_cost' : DB::raw('0 as product_cost');

        $query = DB::table('order_details as detail')
            ->joinSub($orders, 'orders', 'orders.id', '=', 'detail.order_id')
            ->leftJoin('products as product', 'product.id', '=', 'detail.product_id')
            ->whereNull('detail.deleted_at')
            ->whereNotNull('detail.product_id')
            ->where(function ($q) {
                $q->where('detail.type', 'product')->orWhere(function ($legacy) {
                    $legacy->whereNull('detail.type')->whereNull('detail.service_id');
                });
            });

        if ($categoryId) {
            $query->where('product.category_id', $categoryId);
        }
        if ($productId) {
            $query->where('detail.product_id', $productId);
        }

        $incomeCents = [];
        foreach ($query->select('detail.product_id', 'detail.qty', 'detail.price', $costSelect)->cursor() as $line) {
            $qty = (int) ($line->qty ?? 1);
            $cost = (float) ($line->product_cost ?? 0);
            $price = (float) ($line->price ?? 0);
            $pid = (int) $line->product_id;
            $incomeCents[$pid] = ($incomeCents[$pid] ?? 0) + (int) round(($price - $cost) * $qty * 100);
        }

        return $incomeCents;
    }

    /**
     * Record a partial or full supplier payment and sync a 1:1 Other Income transaction.
     */
    public function recordPayment(array $data, ?UploadedFile $receiptFile = null): array
    {
        $productId = (int) $data['product_id'];
        $supplierId = (int) $data['supplier_id'];
        $shopId = !empty($data['shop_id']) ? (int) $data['shop_id'] : null;
        $shopScopeId = $shopId ?: 0;
        $fromDate = Carbon::parse($data['from_date'])->format('Y-m-d');
        $toDate = Carbon::parse($data['to_date'])->format('Y-m-d');
        $paymentDate = Carbon::parse($data['payment_date'])->format('Y-m-d');
        $paymentMethod = trim((string) ($data['payment_method'] ?? 'Cash'));
        $referenceNo = isset($data['reference_no']) && trim((string) $data['reference_no']) !== ''
            ? trim((string) $data['reference_no'])
            : null;
        $note = isset($data['note']) && trim((string) $data['note']) !== ''
            ? trim((string) $data['note'])
            : null;
        $requestKey = !empty($data['payment_request_key']) ? trim((string) $data['payment_request_key']) : null;

        $amountCents = (int) round(((float) $data['amount']) * 100);
        $scopeKey = ConsolidatedProductIncomeSettlement::buildScopeKey($productId, $shopId, $fromDate, $toDate);

        $payloadHash = hash('sha256', json_encode([
            'product_id'     => $productId,
            'supplier_id'    => $supplierId,
            'shop_id'        => $shopId,
            'from_date'      => $fromDate,
            'to_date'        => $toDate,
            'amount_cents'   => $amountCents,
            'payment_date'   => $paymentDate,
            'payment_method' => $paymentMethod,
            'reference_no'   => $referenceNo,
            'note'           => $note,
        ], JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use (
            $productId,
            $supplierId,
            $shopId,
            $shopScopeId,
            $fromDate,
            $toDate,
            $paymentDate,
            $paymentMethod,
            $referenceNo,
            $note,
            $requestKey,
            $payloadHash,
            $amountCents,
            $scopeKey,
            $receiptFile
        ) {
            if ($requestKey) {
                $existing = ConsolidatedProductIncomePayment::withTrashed()
                    ->where('payment_request_key', $requestKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if ($existing->payment_payload_hash !== $payloadHash) {
                        throw new ConflictHttpException(__('consolidated_product_quantity.payment.duplicate_key_mismatch'));
                    }

                    $settlement = $existing->settlement()->first();
                    return [
                        'payment'    => $existing->load(['supplier', 'createdBy', 'otherIncome']),
                        'settlement' => $settlement,
                        'idempotent' => true,
                    ];
                }
            }

            $product = Product::withTrashed()->findOrFail($productId);
            $supplier = Supplier::findOrFail($supplierId);

            // Prevent paying the same underlying sales orders twice across overlapping period filters.
            $overlap = $this->findOverlappingSettlement($productId, $shopScopeId, $fromDate, $toDate, $scopeKey);
            if ($overlap) {
                $overlapShop = $overlap->shop_id
                    ? ($overlap->shop?->name ?: '#' . $overlap->shop_id)
                    : __('consolidated_product_quantity.all_shops');
                $overlapPaidAmount = (float) $overlap->payments()->sum('amount');

                throw ValidationException::withMessages([
                    'period' => __('consolidated_product_quantity.payment.overlapping_period', [
                        'start' => Carbon::parse($overlap->period_start)->format('Y-m-d'),
                        'end'   => Carbon::parse($overlap->period_end)->format('Y-m-d'),
                        'shop'  => $overlapShop,
                        'amount'=> number_format($overlapPaidAmount, 2),
                    ]),
                ]);
            }

            $settlement = ConsolidatedProductIncomeSettlement::query()
                ->where('active_scope_key', $scopeKey)
                ->lockForUpdate()
                ->first();

            if (!$settlement) {
                $settlement = ConsolidatedProductIncomeSettlement::create([
                    'product_id'             => $productId,
                    'supplier_id'            => $supplierId,
                    'shop_id'                => $shopId,
                    'shop_scope_id'          => $shopScopeId,
                    'period_start'           => $fromDate,
                    'period_end'             => $toDate,
                    'active_scope_key'       => $scopeKey,
                    'expected_income_amount' => 0.00,
                    'paid_amount'            => 0.00,
                    'remaining_amount'       => 0.00,
                    'payment_status'         => ConsolidatedProductIncomeSettlement::STATUS_UNPAID,
                    'created_by'             => auth()->id() ?? 1,
                ]);
                $settlement = ConsolidatedProductIncomeSettlement::query()
                    ->where('id', $settlement->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $incomeMap = $this->authoritativeIncomeCentsByProduct($fromDate, $toDate, $shopId, null, $productId);
            $expectedCents = max(0, (int) ($incomeMap[$productId] ?? 0));

            $paidCents = 0;
            foreach ($settlement->payments()->get(['id', 'amount']) as $existingPayment) {
                $paidCents += (int) round(((float) $existingPayment->amount) * 100);
            }
            $outstandingCents = max(0, $expectedCents - $paidCents);

            if ($expectedCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => __('consolidated_product_quantity.payment.no_payable_income'),
                ]);
            }

            if ($outstandingCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => __('consolidated_product_quantity.payment.already_fully_paid'),
                ]);
            }

            if ($amountCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => __('consolidated_product_quantity.payment.amount_min'),
                ]);
            }

            if ($amountCents > $outstandingCents) {
                throw ValidationException::withMessages([
                    'amount' => __('consolidated_product_quantity.payment.amount_exceeds_balance', [
                        'balance' => number_format($outstandingCents / 100, 2),
                    ]),
                ]);
            }

            $userId = auth()->id() ?? 1;
            $receiptPath = null;
            $receiptName = null;
            if ($receiptFile) {
                $destination = '/other_income/receipts';
                $uploadedReceipt = UploadFile::saveFile2($destination, $receiptFile);
                $receiptPath = 'uploads' . $destination . '/' . $uploadedReceipt['unique_name'];
                $receiptName = $uploadedReceipt['original_name'];
            }

            $payment = ConsolidatedProductIncomePayment::create([
                'settlement_id'        => $settlement->id,
                'payment_number'       => ConsolidatedProductIncomePayment::generatePaymentNumber($paymentDate),
                'supplier_id'          => $supplier->id,
                'product_id'           => $product->id,
                'shop_id'              => $shopId,
                'amount'               => number_format($amountCents / 100, 2, '.', ''),
                'payment_date'         => $paymentDate,
                'payment_method'       => $paymentMethod,
                'reference_no'         => $referenceNo,
                'receipt_path'         => $receiptPath,
                'receipt_name'         => $receiptName,
                'note'                 => $note,
                'payment_request_key'  => $requestKey,
                'payment_payload_hash' => $payloadHash,
                'created_by'           => $userId,
            ]);

            $category = $this->resolveOtherIncomeCategory();
            $productLabel = trim(($product->code ? $product->code . ' - ' : '') . ($product->name ?: '#' . $product->id));

            $otherIncome = new OtherIncome();
            $otherIncome->category_id = $category->id;
            $otherIncome->supplier_id = $supplier->id;
            $otherIncome->shop_id = $shopId;
            $otherIncome->title = "Supplier Income: {$productLabel} ({$fromDate} to {$toDate})";
            $otherIncome->income_date = $paymentDate;
            $otherIncome->received_amount = number_format($amountCents / 100, 2, '.', '');
            $otherIncome->payment_status = 'paid';
            $otherIncome->reference_no = $referenceNo ?: $payment->payment_number;
            $otherIncome->description = $this->buildOtherIncomeDescription($product, $payment, $fromDate, $toDate, $note);
            $otherIncome->source_type = OtherIncome::SOURCE_CONSOLIDATED_PRODUCT_INCOME;
            $otherIncome->source_id = $payment->id;
            $otherIncome->created_by = $userId;
            $otherIncome->status = 1;

            if (Schema::hasColumn('other_incomes', 'calculation_period_start')) {
                $otherIncome->calculation_period_start = $fromDate;
            }
            if (Schema::hasColumn('other_incomes', 'calculation_period_end')) {
                $otherIncome->calculation_period_end = $toDate;
            }
            $otherIncome->save();

            $otherIncomePayment = new OtherIncomePayment();
            $otherIncomePayment->other_income_id = $otherIncome->id;
            $otherIncomePayment->payment_number = $this->otherIncomeService->generatePaymentNumber();
            $otherIncomePayment->amount = number_format($amountCents / 100, 2, '.', '');
            $otherIncomePayment->payment_date = $paymentDate;
            $otherIncomePayment->payment_method = $paymentMethod;
            $otherIncomePayment->reference_no = $referenceNo ?: $payment->payment_number;
            $otherIncomePayment->receipt_path = $receiptPath;
            $otherIncomePayment->receipt_name = $receiptName;
            $otherIncomePayment->note = $note ?: "Consolidated Product Income ({$payment->payment_number})";
            $otherIncomePayment->created_by = $userId;
            $otherIncomePayment->save();

            $payment->other_income_id = $otherIncome->id;
            $payment->other_income_payment_id = $otherIncomePayment->id;
            $payment->save();

            $settlement->supplier_id = $supplier->id;
            $settlement->recalculateTotals($expectedCents);

            return [
                'payment'    => $payment->fresh(['supplier', 'createdBy', 'otherIncome']),
                'settlement' => $settlement->fresh(),
                'idempotent' => false,
            ];
        });
    }

    /**
     * Get settlement summary and payment history for a product/period/shop scope.
     */
    public function getPaymentHistory(
        int $productId,
        string $fromDate,
        string $toDate,
        ?int $shopId = null
    ): array {
        $product = Product::withTrashed()->findOrFail($productId);
        $scopeKey = ConsolidatedProductIncomeSettlement::buildScopeKey($productId, $shopId, $fromDate, $toDate);
        $incomeMap = $this->authoritativeIncomeCentsByProduct($fromDate, $toDate, $shopId, null, $productId);
        $expectedCents = max(0, (int) ($incomeMap[$productId] ?? 0));

        $settlement = null;
        $payments = collect();
        if ($this->tablesReady()) {
            $settlement = ConsolidatedProductIncomeSettlement::query()
                ->with(['shop', 'supplier'])
                ->where('active_scope_key', $scopeKey)
                ->first();

            if ($settlement) {
                $payments = $settlement->payments()
                    ->with(['supplier', 'createdBy', 'otherIncome'])
                    ->get();
            }
        }

        $paidCents = 0;
        foreach ($payments as $p) {
            $paidCents += (int) round(((float) $p->amount) * 100);
        }
        $outstandingCents = max(0, $expectedCents - $paidCents);
        $overpaidCents = max(0, $paidCents - $expectedCents);

        return [
            'settlement' => [
                'id'                  => $settlement?->id,
                'product_id'          => $product->id,
                'product_code'        => $product->code ?: '—',
                'product_name'        => $product->name ?: __('consolidated_product_quantity.unknown_product', ['id' => $product->id]),
                'shop_id'             => $shopId,
                'shop_name'           => $settlement?->shop?->name ?: ($shopId ? optional(\App\Models\Shop::find($shopId))->name : __('consolidated_product_quantity.all_shops')),
                'period_start'        => $fromDate,
                'period_end'          => $toDate,
                'total_income_amount' => $expectedCents / 100,
                'total_paid_amount'   => $paidCents / 100,
                'outstanding_balance' => $outstandingCents / 100,
                'overpaid_amount'     => $overpaidCents / 100,
                'payment_status'      => ConsolidatedProductIncomeSettlement::resolvePaymentStatus($expectedCents, $paidCents),
            ],
            'payments' => $payments->map(function (ConsolidatedProductIncomePayment $p) {
                return [
                    'id'                   => $p->id,
                    'payment_number'       => $p->payment_number,
                    'supplier_id'          => $p->supplier_id,
                    'supplier_name'        => $p->supplier?->name ?: '—',
                    'amount'               => (float) $p->amount,
                    'payment_date'         => $p->payment_date ? Carbon::parse($p->payment_date)->format('Y-m-d') : '—',
                    'payment_method'       => $p->payment_method,
                    'reference_no'         => $p->reference_no ?: '—',
                    'note'                 => $p->note ?: '',
                    'receipt_url'          => $p->receipt_url,
                    'receipt_name'         => $p->receipt_name,
                    'other_income_id'      => $p->other_income_id,
                    'created_by_name'      => $p->createdBy?->name ?: 'System',
                    'created_at_formatted' => $p->created_at ? Carbon::parse($p->created_at)->format('Y-m-d H:i') : '—',
                ];
            })->values(),
        ];
    }

    /**
     * Update a supplier payment through its linked Other Income record.
     * The settlement scope remains fixed; financial fields stay synchronized across both ledgers.
     */
    public function updateFromOtherIncome(OtherIncome $otherIncome, array $data): OtherIncome
    {
        return DB::transaction(function () use ($otherIncome, $data) {
            $lockedIncome = OtherIncome::query()
                ->whereKey($otherIncome->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedIncome->isSystemLinked()) {
                throw ValidationException::withMessages([
                    'other_income' => __('other_income.message.system_linked_locked'),
                ]);
            }

            $payment = ConsolidatedProductIncomePayment::query()
                ->whereKey($lockedIncome->source_id)
                ->lockForUpdate()
                ->firstOrFail();
            $settlement = ConsolidatedProductIncomeSettlement::query()
                ->whereKey($payment->settlement_id)
                ->lockForUpdate()
                ->firstOrFail();

            $supplierId = !empty($data['supplier_id']) ? (int) $data['supplier_id'] : 0;
            if ($supplierId <= 0) {
                throw ValidationException::withMessages([
                    'supplier_id' => __('consolidated_product_quantity.payment.supplier_required'),
                ]);
            }
            $supplier = Supplier::findOrFail($supplierId);

            $amountCents = (int) round(((float) ($data['received_amount'] ?? 0)) * 100);
            if ($amountCents <= 0) {
                throw ValidationException::withMessages([
                    'received_amount' => __('consolidated_product_quantity.payment.amount_min'),
                ]);
            }

            $paymentDate = Carbon::parse($data['income_date'])->format('Y-m-d');
            $paymentMethod = trim((string) ($data['payment_method'] ?? $payment->payment_method));
            if (!in_array($paymentMethod, self::ALLOWED_METHODS, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => __('other_income.validation.payment_method_invalid'),
                ]);
            }
            $referenceNo = isset($data['reference_no']) && trim((string) $data['reference_no']) !== ''
                ? trim((string) $data['reference_no'])
                : null;

            $fromDate = Carbon::parse($settlement->period_start)->format('Y-m-d');
            $toDate = Carbon::parse($settlement->period_end)->format('Y-m-d');
            $incomeMap = $this->authoritativeIncomeCentsByProduct(
                $fromDate,
                $toDate,
                $settlement->shop_id ? (int) $settlement->shop_id : null,
                null,
                (int) $payment->product_id
            );
            $expectedCents = max(0, (int) ($incomeMap[(int) $payment->product_id] ?? 0));
            $otherPaidCents = 0;
            foreach ($settlement->payments()->where('id', '!=', $payment->id)->get(['amount']) as $otherPayment) {
                $otherPaidCents += (int) round(((float) $otherPayment->amount) * 100);
            }
            $maxAmountCents = max(0, $expectedCents - $otherPaidCents);
            if ($amountCents > $maxAmountCents) {
                throw ValidationException::withMessages([
                    'received_amount' => __('consolidated_product_quantity.payment.amount_exceeds_balance', [
                        'balance' => number_format($maxAmountCents / 100, 2),
                    ]),
                ]);
            }

            $otherIncomePayment = $payment->otherIncomePayment()->withTrashed()->first()
                ?: OtherIncomePayment::withTrashed()
                    ->where('other_income_id', $lockedIncome->id)
                    ->orderByDesc('id')
                    ->first();
            if (!$otherIncomePayment) {
                $otherIncomePayment = new OtherIncomePayment();
                $otherIncomePayment->other_income_id = $lockedIncome->id;
                $otherIncomePayment->payment_number = $this->otherIncomeService->generatePaymentNumber();
                $otherIncomePayment->created_by = auth()->id() ?? 1;
            } elseif ($otherIncomePayment->trashed()) {
                $otherIncomePayment->restore();
            }

            $payment->supplier_id = $supplier->id;
            $payment->amount = number_format($amountCents / 100, 2, '.', '');
            $payment->payment_date = $paymentDate;
            $payment->payment_method = $paymentMethod;
            $payment->reference_no = $referenceNo;
            $payment->payment_payload_hash = hash('sha256', json_encode([
                'product_id'     => (int) $payment->product_id,
                'supplier_id'    => $supplier->id,
                'shop_id'        => $payment->shop_id ? (int) $payment->shop_id : null,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'amount_cents'   => $amountCents,
                'payment_date'   => $paymentDate,
                'payment_method' => $paymentMethod,
                'reference_no'   => $referenceNo,
                'note'           => $payment->note,
            ], JSON_UNESCAPED_UNICODE));
            $payment->save();

            $settlement->supplier_id = $supplier->id;
            $lockedIncome->category_id = (int) $data['category_id'];
            $lockedIncome->supplier_id = $supplier->id;
            $lockedIncome->title = $data['title'] ?? $lockedIncome->title;
            $lockedIncome->income_date = $paymentDate;
            $lockedIncome->received_amount = number_format($amountCents / 100, 2, '.', '');
            $lockedIncome->payment_status = 'paid';
            $lockedIncome->reference_no = $referenceNo;
            $lockedIncome->description = $data['description'] ?? null;
            // Shop and status define the source transaction's scope and remain unchanged.
            $lockedIncome->save();

            $otherIncomePayment->amount = number_format($amountCents / 100, 2, '.', '');
            $otherIncomePayment->payment_date = $paymentDate;
            $otherIncomePayment->payment_method = $paymentMethod;
            $otherIncomePayment->reference_no = $referenceNo;
            $otherIncomePayment->save();

            $payment->other_income_payment_id = $otherIncomePayment->id;
            $payment->save();

            $settlement->recalculateTotals($expectedCents);

            return $lockedIncome->fresh();
        });
    }

    /**
     * Void/delete a payment installment and soft-delete its linked Other Income records atomically.
     */
    public function deletePayment(ConsolidatedProductIncomePayment $payment): ConsolidatedProductIncomeSettlement
    {
        return DB::transaction(function () use ($payment) {
            $lockedPayment = ConsolidatedProductIncomePayment::query()
                ->where('id', $payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $settlement = ConsolidatedProductIncomeSettlement::query()
                ->where('id', $lockedPayment->settlement_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->other_income_payment_id) {
                $otherPayment = OtherIncomePayment::find($lockedPayment->other_income_payment_id);
                if ($otherPayment && !$otherPayment->trashed()) {
                    $otherPayment->delete();
                }
            }

            if ($lockedPayment->other_income_id) {
                $otherIncome = OtherIncome::find($lockedPayment->other_income_id);
                if ($otherIncome && !$otherIncome->trashed()) {
                    $otherIncome->delete();
                }
            }

            $lockedPayment->delete();

            return $this->recalculateSettlementTotals($settlement);
        });
    }

    /**
     * Permanently remove a system-linked Other Income and its source payment together.
     */
    public function destroyLinkedIncome(OtherIncome $otherIncome): void
    {
        DB::transaction(function () use ($otherIncome) {
            $payment = ConsolidatedProductIncomePayment::withTrashed()
                ->whereKey($otherIncome->source_id)
                ->lockForUpdate()
                ->first();

            $settlement = $payment
                ? ConsolidatedProductIncomeSettlement::withTrashed()
                    ->whereKey($payment->settlement_id)
                    ->lockForUpdate()
                    ->first()
                : null;

            $lockedIncome = OtherIncome::withTrashed()
                ->whereKey($otherIncome->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$lockedIncome->isSystemLinked()
                || $lockedIncome->source_id != $otherIncome->source_id
                || ($payment && $payment->other_income_id && (int) $payment->other_income_id !== (int) $lockedIncome->id)
            ) {
                throw ValidationException::withMessages([
                    'other_income' => __('other_income.message.system_linked_locked'),
                ]);
            }

            // Deleting the income cascades its installment rows and nulls their
            // optional references from the consolidated payment before it is purged.
            $lockedIncome->forceDelete();
            $payment?->forceDelete();

            if ($settlement) {
                $this->recalculateSettlementTotals($settlement);
            }
        });
    }

    private function recalculateSettlementTotals(
        ConsolidatedProductIncomeSettlement $settlement
    ): ConsolidatedProductIncomeSettlement {
        $fromDate = Carbon::parse($settlement->period_start)->format('Y-m-d');
        $toDate = Carbon::parse($settlement->period_end)->format('Y-m-d');
        $incomeMap = $this->authoritativeIncomeCentsByProduct(
            $fromDate,
            $toDate,
            $settlement->shop_id ? (int) $settlement->shop_id : null,
            null,
            (int) $settlement->product_id
        );
        $expectedCents = max(0, (int) ($incomeMap[(int) $settlement->product_id] ?? 0));

        return $settlement->recalculateTotals($expectedCents);
    }

    public function findOverlappingSettlement(
        int $productId,
        int $shopScopeId,
        string $fromDate,
        string $toDate,
        string $currentScopeKey
    ): ?ConsolidatedProductIncomeSettlement {
        $query = ConsolidatedProductIncomeSettlement::query()
            ->where('product_id', $productId)
            // paid_amount is a cached total; use active payment rows so a voided
            // payment cannot leave stale settlement data blocking a new payment.
            ->whereHas('payments', fn ($payments) => $payments->where('amount', '>', 0))
            ->where('active_scope_key', '!=', $currentScopeKey)
            ->whereDate('period_start', '<=', $toDate)
            ->whereDate('period_end', '>=', $fromDate);

        if ($shopScopeId > 0) {
            $query->whereIn('shop_scope_id', [0, $shopScopeId]);
        }

        return $query->orderBy('period_start')->orderBy('id')->first();
    }

    private function resolveOtherIncomeCategory(): OtherIncomeCategory
    {
        return OtherIncomeCategory::firstOrCreate(
            ['code' => 'consolidated_product_income'],
            [
                'name'              => 'Supplier Product Income',
                'requires_supplier' => true,
                'description'       => 'Supplier payments collected from Consolidated Product Quantity report',
                'ordering'          => 9,
                'status'            => 1,
                'is_system'         => true,
            ]
        );
    }

    private function buildOtherIncomeDescription(
        Product $product,
        ConsolidatedProductIncomePayment $payment,
        string $fromDate,
        string $toDate,
        ?string $note
    ): string {
        $parts = [
            "Payment #: {$payment->payment_number}",
            "Product: " . ($product->code ? "{$product->code} - " : '') . ($product->name ?: "#{$product->id}"),
            "Period: {$fromDate} to {$toDate}",
        ];
        if ($note) {
            $parts[] = "Note: {$note}";
        }
        return implode(' | ', $parts);
    }
}
