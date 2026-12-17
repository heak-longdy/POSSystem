<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderRequest;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\CustomerPoint;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderPayment;
use App\Models\Shop;
use App\Models\ShopProduct;
use App\Models\ShopService;
use App\Models\StockHistory;
use App\Models\StockOnHand;
use App\Models\StockOut;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use App\Services\InvoiceService;
use App\Services\OrderPricing;
use Throwable;

class OrderController extends Controller
{
    protected $layout = 'admin::pages.order.';
    protected $routeName = 'order';

    public function index(Request $req)
    {
        if (!$req->status) {
            return redirect()->route('admin-' . $this->routeName . '-list', 'Pending');
        }

        $status = $this->normalizeOrderStatusTab($req->status);
        if (!$status) {
            return redirect()->route('admin-' . $this->routeName . '-list', 'Pending');
        }

        $dates = $this->dateRange($req, false);
        $paymentStatus = $this->orderPaymentStatusForTab($status)
            ?: $this->normalizePaymentStatus($req->payment_status);

        $data['status'] = $status;
        $data['routeName'] = $this->routeName;
        $data['shop'] = $req->shop_id ? Shop::find($req->shop_id) : null;
        $data['barber'] = null;
        $data['firstMonthDay'] = $dates['from'];
        $data['lastMonthDay'] = $dates['to'];

        $query = $status === 'trash'
            ? Order::forUser()->onlyTrashed()
            : Order::forUser();

        $data['data'] = $query->with([
                'shop',
                'customer',
                'completedOutgoingBalanceTransfer.newOrder',
                'latestPayment',
                'orderDetails' => function ($detail) {
                    $detail->withTrashed()->with(['service', 'product']);
                },
            ])
            ->when($dates['from'], function ($query) use ($dates) {
                $query->whereDate('order_date', '>=', $dates['from']);
            })
            ->when($dates['to'], function ($query) use ($dates) {
                $query->whereDate('order_date', '<=', $dates['to']);
            })
            ->when($req->shop_id, function ($query) use ($req) {
                $query->where('shop_id', $req->shop_id);
            })
            ->when($paymentStatus, function ($query) use ($paymentStatus) {
                $query->where('payment_status', $paymentStatus);
            })
            ->when($status === 'all' && !$paymentStatus, function ($query) {
                $query->where('payment_status', '!=', 'Cancel');
            })
            ->when($req->search, function ($query) use ($req) {
                $search = trim((string) $req->search);
                $numericId = (ctype_digit($search) || is_numeric($search)) ? (int) ltrim($search, '0') : null;
                $query->where(function ($q) use ($search, $numericId) {
                    $q->where('invoice_number', 'like', '%' . $search . '%')
                        ->orWhereHas('shop', function ($shop) use ($search) {
                            $shop->where('name', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('customer', function ($customer) use ($search, $numericId) {
                            $customer->where('name', 'like', '%' . $search . '%')
                                ->orWhere('phone', 'like', '%' . $search . '%')
                                ->orWhere('code', 'like', '%' . $search . '%');
                            if ($numericId && $numericId > 0) {
                                $customer->orWhere('id', $numericId);
                            }
                        })
                        ->orWhereHas('orderDetails.product', function ($product) use ($search) {
                            $product->where('name', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('orderDetails.service', function ($service) use ($search) {
                            $service->where('name', 'like', '%' . $search . '%');
                        });
                });
            })
            ->orderBy('id', 'desc')
            ->paginate(50)
            ->appends($req->query());

        $this->decorateRows($data['data']);

        return view($this->layout . 'orders', $data);
    }

    public function product(Request $req)
    {
        $dates = $this->dateRange($req, false);
        $from = $dates['from'];
        $to = $dates['to'];

        $data['firstMonthDay'] = $from;
        $data['lastMonthDay'] = $to;
        $data['startDate'] = Carbon::now()->firstOfMonth()->format('Y-m-d');
        $data['data'] = Order::forUser()->with(['shop'])
            ->when($from && $to, function ($q) use ($from, $to) {
                $q->whereBetween(DB::raw('DATE(order_date)'), [$from, $to]);
            })
            ->when($req->shop_id, function ($q) use ($req) {
                $q->where('shop_id', $req->shop_id);
            })
            ->paginate(50)
            ->appends($req->query());
        $data['shops'] = Shop::where('status', 1)->get();
        $data['barbers'] = Barber::where('status', 1)->get();

        foreach ($data['data'] as $item) {
            $item->orders = OrderDetail::with(['product'])->where('order_id', $item->id)->get();
        }

        return view($this->layout . 'index', $data);
    }

    public function onCreate(Request $req)
    {
        return view($this->layout . 'createOrder', $this->formData());
    }

    public function previewPreviousBalance(Request $req)
    {
        $customerId = (int) $req->customer_id;
        $excludeOrderId = $req->order_id ? (int) $req->order_id : null;

        $preview = app(\App\Services\OrderBalanceTransferService::class)->previewPreviousBalance($customerId, $excludeOrderId);

        return response()->json([
            'message' => 'success',
            'status' => 200,
            'data' => $preview,
        ]);
    }

    public function onEdit(Request $req)
    {
        return $this->edit($req->id);
    }

    public function edit($id = null)
    {
        if (!$id) {
            return redirect()->route('admin-' . $this->routeName . '-list', 1);
        }

        $order = Order::with([
            'customer',
            'shop',
            'barber',
            'payments.createdBy',
            'orderDetails.service',
            'orderDetails.product',
            'incomingBalanceTransfers.previousOrder',
            'completedOutgoingBalanceTransfer.newOrder',
        ])->find($id);
        if (!$order) {
            Session::flash('warning', __('order.message.not_found'));
            return redirect()->route('admin-' . $this->routeName . '-list', 1);
        }

        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        return view($this->layout . 'createOrder', $this->formData($order));
    }

    public function show($id = null)
    {
        if (!$id) {
            return redirect()->route('admin-' . $this->routeName . '-list', 'Pending');
        }

        $order = Order::withTrashed()->with([
            'customer',
            'shop',
            'createdBy',
            'barber',
            'orderDetails' => function ($detail) {
                $detail->withTrashed()->with(['service', 'product']);
            },
            'payments.createdBy',
            'incomingBalanceTransfers.previousOrder',
            'completedOutgoingBalanceTransfer.newOrder',
        ])->find($id);

        if (!$order) {
            Session::flash('warning', __('order.message.not_found'));
            return redirect()->route('admin-' . $this->routeName . '-list', 'Pending');
        }

        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        $data['order'] = $order;
        $data['routeName'] = $this->routeName;
        $data['paymentRemainingAmount'] = $this->remainingPaymentCents($order) / 100;
        $data['invoicePreviousBalance'] = (float) ($order->previous_balance ?? 0);
        $data['canEdit'] = $order->payment_status === 'Pending' && !$order->trashed() && !$order->isTransferred();
        $data['canAddPayment'] = $order->payment_status !== 'Cancel' && !$order->trashed() && $data['paymentRemainingAmount'] > 0 && !$order->isTransferred();
        $data['canCancel'] = $order->payment_status === 'Pending' && !$order->trashed() && (float) ($order->paid_amount ?? 0) <= 0 && !$order->isTransferred();
        $data['canReject'] = $data['canCancel'];
        $data['latestPaymentRecord'] = $order->getLatestPaymentRecord();
        $data['latestPaymentNote'] = (string) ($data['latestPaymentRecord']?->note ?? '');

        return view($this->layout . 'detail', $data);
    }

    public function Save(OrderRequest $req, $id = '')
    {
        $orderId = $id ?: $req->id;
        $dataCarts = $this->decodeCart($req);

        DB::beginTransaction();
        try {
            $order = $orderId
                ? Order::with('orderDetails')->findOrFail($orderId)
                : new Order();

            if ($order->exists && !$order->isOwnedBy(Auth::user())) {
                abort(403, 'Unauthorized access to order.');
            }

            if ($order->exists && $order->payment_status !== 'Pending') {
                throw ValidationException::withMessages([
                    'payment_status' => 'Only Pending orders can be updated.',
                ]);
            }

            if ($order->exists && $order->isTransferred()) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot edit an order whose balance has already been transferred to a newer order.',
                ]);
            }

            // Capture references before the existing edit flow replaces the details.
            $pricingSources = [];
            $usedDetailIds = [];
            foreach ($dataCarts as $index => $cart) {
                if (!empty($cart->is_bonus) || ($cart->product_type ?? null) !== 'product' || empty($cart->id)) {
                    continue;
                }
                $source = $order->exists ? $order->orderDetails->firstWhere('id', $cart->id) : null;
                if (!$source || $source->type !== 'product'
                    || (int) $source->product_id !== (int) ($cart->product_id ?? 0)
                    || (int) $order->shop_id !== (int) $req->shop_id
                    || isset($usedDetailIds[$source->id])) {
                    throw ValidationException::withMessages([
                        'dataCarts' => __('order.validation.pricing_reference_invalid'),
                    ]);
                }
                $usedDetailIds[$source->id] = true;
                $pricingSources[$index] = $source;
            }

            $isEditingOrder = $order->exists;
            $oldBonusByProduct = [];
            if ($isEditingOrder) {
                foreach ($order->orderDetails as $detail) {
                    if (!empty($detail->is_bonus) && $detail->type === 'product' && !empty($detail->product_id)) {
                        $pId = (int) $detail->product_id;
                        $oldBonusByProduct[$pId] = ($oldBonusByProduct[$pId] ?? 0.0) + (float) ($detail->qty ?? 0);
                    }
                }

                $this->reverseOrderEffects($order, false);
                OrderDetail::withTrashed()
                    ->where('order_id', $order->id)
                    ->forceDelete();
            }

            $order->fill($this->payload($req, $order));
            if (!$order->exists) {
                $order->invoice_number = $this->nextInvoiceNumber();
                $order->creation_request_key = $req->creation_request_key ?: null;
                $order->creation_payload_hash = $req->previous_balance_fingerprint ?: null;

                // Capture authoritative previous balance for new order
                $preview = app(\App\Services\OrderBalanceTransferService::class)->previewPreviousBalance((int) $req->customer_id);
                $order->previous_balance = (float) $preview['previous_balance'];
            }
            if (!$order->exists || empty($order->created_by)) {
                $order->created_by = Auth::id();
            }
            $order->save();

            if ($isEditingOrder) {
                $newBonusByProduct = [];
                foreach ($dataCarts as $cart) {
                    if (!empty($cart->is_bonus) && ($cart->product_type ?? 'product') === 'product' && !empty($cart->product_id)) {
                        $pId = (int) $cart->product_id;
                        $qty = round((float) ($cart->product_qty ?? 0), 2);
                        $newBonusByProduct[$pId] = ($newBonusByProduct[$pId] ?? 0.0) + $qty;
                    }
                }
                $this->applyBonusStockDelta($order, $oldBonusByProduct, $newBonusByProduct);
            }

            $totalPoint = 0;
            foreach ($dataCarts as $index => $cart) {
                $detail = $this->createDetail($order, $cart, $pricingSources[$index] ?? null);
                if (!$isEditingOrder || empty($detail->is_bonus)) {
                    $this->applyDetailStock($order, $detail);
                }
                $totalPoint += (int) ($detail->point ?? 0);
            }

            $order->load('orderDetails');
            $totals = app(OrderPricing::class)->totals($order->orderDetails);
            $order->update([
                'total_point' => $totalPoint,
                'total_price' => $totals['total_price'],
                'total_discount' => $totals['total_discount'],
                'total_commission' => $totals['total_commission'],
            ]);
            $this->adjustCustomerPoint($order, 1);

            // Enforce customer full-payment restriction
            $customer = Customer::find((int) $req->customer_id);
            if ($customer && $customer->isFullPaymentRestricted()) {
                $totalDueCents = $this->paymentCents((float) $totals['total_price'] + (float) $order->previous_balance);
                $paidAmountCents = $this->paymentCents($req->partial_payment_amount ?? 0, 'partial_payment_amount');

                if ($totalDueCents > 0 && $paidAmountCents < $totalDueCents) {
                    throw ValidationException::withMessages([
                        'partial_payment_amount' => [
                            __('order.validation.full_payment_required'),
                        ],
                    ]);
                }
            }

            // Consolidate eligible previous balances if creating a new order with previous balance
            if (!$orderId && (float) $order->previous_balance > 0) {
                app(\App\Services\OrderBalanceTransferService::class)->consolidateBalances($order, Auth::id());
            }

            $this->recordInitialPayment(
                $order,
                (float) ($req->partial_payment_amount ?? 0),
                $req->pay_way,
                $req->order_date,
                $req->partial_payment_note
            );

            DB::commit();
            Session::flash('success', $orderId ? __('order.message.update_success') : __('order.message.create_success'));

            $savedOrder = $order->fresh();
            if ($savedOrder->shop_id) {
                session(['last_order_shop_id' => $savedOrder->shop_id]);
            }

            return response()->json([
                'message' => 'success',
                'status' => 200,
                'id' => $savedOrder->id,
                'payment_status' => $savedOrder->payment_status,
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'error',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateStatus($id = '', $status = '')
    {
        if ($id) {
            $order = Order::find($id);
            if ($order && !$order->isOwnedBy(Auth::user())) {
                abort(403, 'Unauthorized access to order.');
            }
        }

        return response()->json([
            'message' => 'unsuccess',
            'status' => 422,
            'error' => 'Order status is managed through payment status.',
        ], 422);
    }

    public function updatePaymentStatus(Request $req, $id)
    {
        $order = Order::where('id', $id)->firstOrFail();
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        $newStatus = $req->payment_status;
        if (!in_array($newStatus, ['Paid', 'Cancel'])) {
            return response()->json(['message' => 'error', 'error' => 'Invalid payment status.'], 422);
        }

        if ($newStatus === 'Cancel') {
            return $this->cancelOrder($id);
        }

        DB::beginTransaction();
        try {
            $order = Order::where('id', $id)->lockForUpdate()->firstOrFail();
            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot modify payment status of an order whose balance was transferred to a newer order.',
                ]);
            }
            if ($order->payment_status === 'Cancel') {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot add payment to a rejected order.',
                ]);
            }

            if ($order->payment_status !== 'Paid') {
                $remaining = $this->remainingPaymentCents($order) / 100;
                if ($remaining > 0) {
                    OrderPayment::create([
                        'order_id' => $order->id,
                        'amount' => $remaining,
                        'payment_method' => $req->payment_method ?: ($order->pay_way ?: 'Cash'),
                        'payment_date' => Carbon::now()->format('Y-m-d H:i:s'),
                        'note' => $req->note ?: ($order->payment_status === 'Partial' ? 'Paid remaining balance.' : 'Paid in full.'),
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            $order = $this->syncOrderPaymentState($order);
            DB::commit();
            Session::flash('success', __('order.message.payment_status_success'));

            return response()->json($this->paymentResponse($order));
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('order.message.payment_status_error'));

            return response()->json(['message' => 'error', 'error' => $e->getMessage()], 500);
        }
    }

    public function getPaymentDetails($id)
    {
        $order = Order::with([
            'payments.createdBy',
            'customer',
            'shop',
            'barber',
            'incomingBalanceTransfers.previousOrder',
            'completedOutgoingBalanceTransfer.newOrder',
        ])->find($id);
        if (!$order) {
            return response()->json(['message' => 'error', 'error' => 'Order not found.'], 404);
        }

        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        $res = $this->paymentResponse($order);
        $res['customer_name'] = $order->customer?->name ?: ($order->customer?->phone ?: 'Walk-in customer');
        $res['shop_name'] = $order->shop?->name ?: '---';
        $res['barber_name'] = $order->barber?->name ?: '---';
        $res['order_date'] = $order->order_date ? Carbon::parse($order->order_date)->format('d M Y, h:i A') : '---';

        return response()->json($res);
    }

    public function addPayment(Request $req, $id)
    {
        $order = Order::where('id', $id)->firstOrFail();
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        $req->validate([
            'amount' => 'required|numeric|min:0.01|multiple_of:0.01',
            'payment_method' => 'nullable|string|max:50',
            'payment_date' => 'nullable|date',
            'note' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $order = Order::where('id', $id)->lockForUpdate()->firstOrFail();
            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot add payment to an order whose balance was transferred to a newer order.',
                ]);
            }
            if ($order->payment_status === 'Cancel') {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot add payment to a rejected order.',
                ]);
            }
            if ($order->payment_status === 'Paid') {
                throw ValidationException::withMessages([
                    'payment_status' => 'Order is already fully paid.',
                ]);
            }
            $amountCents = $this->paymentCents($req->amount);
            if ($amountCents > $this->remainingPaymentCents($order)) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount exceeds remaining balance.',
                ]);
            }

            $paymentMethod = $req->payment_method ?: ($order->pay_way ?: 'Cash');
            $paymentDate = $req->payment_date
                ? Carbon::parse($req->payment_date)->format('Y-m-d H:i:s')
                : Carbon::now()->format('Y-m-d H:i:s');

            OrderPayment::create([
                'order_id' => $order->id,
                'amount' => $amountCents / 100,
                'payment_method' => $paymentMethod,
                'payment_date' => $paymentDate,
                'note' => $req->note,
                'created_by' => Auth::id(),
            ]);

            $order = $this->syncOrderPaymentState($order);
            DB::commit();

            return response()->json($this->paymentResponse($order));
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'error' => $e->getMessage()], 500);
        }
    }

    public function updatePayment(Request $req, $paymentId)
    {
        $payment = OrderPayment::where('id', $paymentId)->firstOrFail();
        $order = Order::where('id', $payment->order_id)->firstOrFail();
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        $req->validate([
            'amount' => 'required|numeric|min:0.01|multiple_of:0.01',
            'payment_method' => 'nullable|string|max:50',
            'payment_date' => 'nullable|date',
            'note' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $payment = OrderPayment::where('id', $paymentId)->lockForUpdate()->firstOrFail();
            $order = Order::where('id', $payment->order_id)->lockForUpdate()->firstOrFail();
            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot edit payment on an order whose balance was transferred to a newer order.',
                ]);
            }
            if ($order->payment_status === 'Cancel') {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot edit payment on a rejected order.',
                ]);
            }

            $amountCents = $this->paymentCents($req->amount);
            $availableBalanceCents = $this->remainingPaymentCents($order) + $this->paymentCents($payment->amount);
            if ($amountCents > $availableBalanceCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount exceeds available balance.',
                ]);
            }

            $updateData = [
                'amount' => $amountCents / 100,
                'note' => $req->note,
            ];

            if ($req->filled('payment_method')) {
                $updateData['payment_method'] = $req->payment_method;
            }
            if ($req->filled('payment_date')) {
                $updateData['payment_date'] = Carbon::parse($req->payment_date)->format('Y-m-d H:i:s');
            }

            $payment->update($updateData);

            $order = $this->syncOrderPaymentState($order);
            DB::commit();

            return response()->json($this->paymentResponse($order));
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'error' => $e->getMessage()], 500);
        }
    }

    public function deletePayment($paymentId)
    {
        $payment = OrderPayment::where('id', $paymentId)->firstOrFail();
        $order = Order::where('id', $payment->order_id)->firstOrFail();
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        DB::beginTransaction();
        try {
            $payment = OrderPayment::where('id', $paymentId)->lockForUpdate()->firstOrFail();
            $order = Order::where('id', $payment->order_id)->lockForUpdate()->firstOrFail();
            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot delete payment on an order whose balance was transferred to a newer order.',
                ]);
            }
            if ($order->payment_status === 'Cancel') {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot delete payment on a rejected order.',
                ]);
            }

            $latestPayment = $order->getLatestPaymentRecord();
            if (!$latestPayment || (int) $payment->id !== (int) $latestPayment->id) {
                throw ValidationException::withMessages([
                    'payment_id' => 'Only the most recent payment record can be deleted.',
                ]);
            }

            $payment->delete();
            $order = $this->syncOrderPaymentState($order);
            DB::commit();

            return response()->json($this->paymentResponse($order));
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'error' => $e->getMessage()], 500);
        }
    }

    public function sendPaymentReminder(Request $req, $id)
    {
        $order = Order::with(['customer', 'shop'])->find($id);
        if (!$order) {
            return response()->json(['message' => 'error', 'error' => 'Order not found.'], 404);
        }

        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        if ($order->payment_status === 'Cancel') {
            return response()->json(['message' => 'error', 'error' => 'Cannot send reminder for a rejected order.'], 422);
        }

        $remaining = (float) $order->remaining_amount;
        if ($remaining <= 0) {
            return response()->json(['message' => 'error', 'error' => 'This order does not have any outstanding balance.'], 422);
        }

        $customerName = $order->customer?->name ?: 'Customer';
        $invoice = $order->invoice_number ?: '#' . $order->id;
        $totalFormatted = '$' . number_format((float) ($order->total_price ?? 0), 2);
        $paidFormatted = '$' . number_format((float) ($order->paid_amount ?? 0), 2);
        $remainingFormatted = '$' . number_format($remaining, 2);
        $orderDateFormatted = $order->order_date ? Carbon::parse($order->order_date)->format('d M Y, h:i A') : '---';

        $title = "Payment Reminder: Order {$invoice}";
        $description = "Dear {$customerName}, this is a friendly reminder that you have an outstanding balance of {$remainingFormatted} (Total: {$totalFormatted}, Paid: {$paidFormatted}) for your order on {$orderDateFormatted}.";

        $notification = null;
        try {
            $notification = Notification::create([
                'title' => $title,
                'description' => $description,
                'type' => 'order_payment_reminder',
                'order_id' => $order->id,
                'user_id' => Auth::id(),
                'member_id' => $order->customer_id,
                'garage_id' => $order->shop_id,
                'status' => 1,
                'type_send' => 'admin_to_customer',
            ]);
        } catch (\Throwable $e) {
            // Notification table might not be present or driver-specific
        }

        return response()->json([
            'message' => 'success',
            'status' => 200,
            'notification' => $notification,
            'success_message' => "Payment reminder sent successfully for order {$invoice}."
        ]);
    }

    public function cancelOrder($id)
    {
        $order = Order::with('orderDetails')->where('id', $id)->firstOrFail();
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        DB::beginTransaction();
        try {
            $order = Order::with(['orderDetails', 'completedOutgoingBalanceTransfer', 'incomingBalanceTransfers'])
                ->where('id', $id)->lockForUpdate()->firstOrFail();

            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Cannot cancel an order whose balance has been transferred to a newer order.',
                ]);
            }

            if ($order->payment_status !== 'Pending' || (float) ($order->paid_amount ?? 0) > 0) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Only unpaid pending orders can be rejected.',
                ]);
            }

            // Reverse incoming balance transfers back to their source orders
            app(\App\Services\OrderBalanceTransferService::class)->reverseTransfersForOrder(
                $order,
                'Order cancelled by user',
                Auth::id()
            );

            $this->reverseOrderEffects($order);
            $order->update([
                'payment_status' => 'Cancel',
                'payment_date' => null,
            ]);

            DB::commit();
            Session::flash('success', __('order.message.reject_success'));

            return response()->json(['message' => 'success', 'status' => 200]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'error', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('order.message.reject_error'));

            return response()->json(['message' => 'error', 'error' => $e->getMessage()], 500);
        }
    }

    public function delete($id = '')
    {
        $order = Order::with(['orderDetails', 'completedOutgoingBalanceTransfer', 'incomingBalanceTransfers'])->findOrFail($id);
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        DB::beginTransaction();
        try {
            $order = Order::with(['orderDetails', 'completedOutgoingBalanceTransfer', 'incomingBalanceTransfers'])
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'order' => 'Cannot delete an order whose balance has been transferred to another order.',
                ]);
            }

            app(\App\Services\OrderBalanceTransferService::class)->reverseTransfersForOrder(
                $order,
                'Order deleted by user',
                Auth::id()
            );

            if ($order->payment_status !== 'Cancel') {
                $this->reverseOrderEffects($order);
            }

            OrderDetail::where('order_id', $order->id)->delete();
            $order->delete();

            DB::commit();
            $message = __('order.message.delete_success');
            Session::flash('success', $message);

            return response()->json(['message' => 'success', 'status' => 200, 'successMessage' => $message]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'unsuccess', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('order.message.delete_error'));

            return response()->json(['message' => 'unsuccess', 'status' => 404, 'error' => $e->getMessage()], 404);
        }
    }

    public function restore($id = '')
    {
        $order = Order::withTrashed()->findOrFail($id);
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        DB::beginTransaction();
        try {
            $order = Order::withTrashed()->findOrFail($id);
            $order->restore();
            OrderDetail::withTrashed()
                ->where('order_id', $order->id)
                ->restore();
            $order->load('orderDetails');

            if ($order->payment_status !== 'Cancel') {
                $this->applyOrderEffects($order);
            }

            DB::commit();
            $message = __('order.message.restore_success');
            Session::flash('success', $message);

            return response()->json(['message' => 'success', 'status' => 200, 'successMessage' => $message]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'unsuccess', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('order.message.restore_error'));

            return response()->json(['message' => 'unsuccess', 'status' => 404, 'error' => $e->getMessage()], 404);
        }
    }

    public function destroy($id = '')
    {
        $order = Order::withTrashed()->findOrFail($id);
        if (!$order->isOwnedBy(Auth::user())) {
            abort(403, 'Unauthorized access to order.');
        }

        DB::beginTransaction();
        try {
            $order = Order::withTrashed()
                ->with(['orderDetails', 'completedOutgoingBalanceTransfer', 'incomingBalanceTransfers'])
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->isTransferred()) {
                throw ValidationException::withMessages([
                    'order' => 'Cannot permanently delete an order whose balance has been transferred to another order.',
                ]);
            }

            app(\App\Services\OrderBalanceTransferService::class)->reverseTransfersForOrder(
                $order,
                'Order permanently deleted by user',
                Auth::id()
            );

            if (!$order->trashed() && $order->payment_status !== 'Cancel') {
                $this->reverseOrderEffects($order);
            }

            \App\Models\OrderBalanceTransfer::where(function ($query) use ($order) {
                $query->where('new_order_id', $order->id)
                    ->orWhere('previous_order_id', $order->id);
            })->delete();

            OrderDetail::withTrashed()
                ->where('order_id', $order->id)
                ->forceDelete();
            OrderPayment::withTrashed()
                ->where('order_id', $order->id)
                ->forceDelete();
            $order->forceDelete();

            DB::commit();
            $message = __('order.message.delete_success');
            Session::flash('success', $message);

            return response()->json(['message' => 'success', 'status' => 200, 'successMessage' => $message]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['message' => 'unsuccess', 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            DB::rollBack();
            Session::flash('warning', __('order.message.delete_error'));

            return response()->json(['message' => 'unsuccess', 'status' => 404, 'error' => $e->getMessage()], 404);
        }
    }

    public function report(Request $req)
    {
        $dates = $this->dateRange($req, false);
        $itemSelect = ['id', 'name', 'phone'];
        $status = $this->normalizeOrderStatusTab($req->status);
        $paymentStatus = $this->orderPaymentStatusForTab($status)
            ?: $this->normalizePaymentStatus($req->payment_status ?: $req->status);

        $data = OrderDetail::with([
            'product:id,name',
            'service:id,name',
            'order' => function ($order) use ($itemSelect) {
                $order->with([
                    'shop' => function ($query) use ($itemSelect) {
                        $query->select($itemSelect);
                    },
                    'customer' => function ($query) use ($itemSelect) {
                        $query->select($itemSelect);
                    },
                ]);
            },
        ])
            ->whereHas('order', function ($query) use ($req, $dates, $paymentStatus, $status) {
                $query->forUser()
                    ->when($dates['from'], function ($q) use ($dates) {
                        $q->whereDate('order_date', '>=', $dates['from']);
                    })
                    ->when($dates['to'], function ($q) use ($dates) {
                        $q->whereDate('order_date', '<=', $dates['to']);
                    })
                    ->when($req->shop_id, function ($q) use ($req) {
                        $q->where('shop_id', $req->shop_id);
                    })
                    ->when($paymentStatus, function ($q) use ($paymentStatus) {
                        $q->where('payment_status', $paymentStatus);
                    })
                    ->when($status === 'all' && !$paymentStatus, function ($q) {
                        $q->where('payment_status', '!=', 'Cancel');
                    })
                    ->when($req->search, function ($q) use ($req) {
                        $search = trim((string) $req->search);
                        $numericId = (ctype_digit($search) || is_numeric($search)) ? (int) ltrim($search, '0') : null;
                        $q->where(function ($sub) use ($search, $numericId) {
                            $sub->where('invoice_number', 'like', '%' . $search . '%')
                                ->orWhereHas('customer', function ($c) use ($search, $numericId) {
                                    $c->where('name', 'like', '%' . $search . '%')
                                        ->orWhere('phone', 'like', '%' . $search . '%')
                                        ->orWhere('code', 'like', '%' . $search . '%');
                                    if ($numericId && $numericId > 0) {
                                        $c->orWhere('id', $numericId);
                                    }
                                });
                        });
                    });
            })
            ->orderBy('id', 'desc')
            ->get();

        return response()->json($data);
    }

    // Limit cent normalization to order payments; keep shared pricing/report models unchanged.
    protected function paymentCents($amount, string $field = 'amount'): int
    {
        $cents = round((float) ($amount ?? 0) * 100);
        // Reject overflow before an integer cast could turn an excessive payment negative.
        if (!is_finite($cents) || $cents >= PHP_INT_MAX || $cents <= PHP_INT_MIN) {
            throw ValidationException::withMessages([$field => 'Payment amount is too large.']);
        }

        return (int) $cents;
    }

    protected function remainingPaymentCents(Order $order): int
    {
        $dueCents = $this->paymentCents((float) ($order->total_price ?? 0) + (float) ($order->previous_balance ?? 0));
        $paidCents = $this->paymentCents($order->paid_amount);
        $transferredOutCents = $this->paymentCents($order->transferred_out_amount);

        return max(0, $dueCents - $paidCents - $transferredOutCents);
    }

    protected function syncOrderPaymentState(Order $order)
    {
        $totalPaidCents = $this->paymentCents(OrderPayment::where('order_id', $order->id)->sum('amount'));
        $totalDueCents = $this->paymentCents((float) ($order->total_price ?? 0) + (float) ($order->previous_balance ?? 0));
        $transferredOutCents = $this->paymentCents($order->transferred_out_amount);

        if ($transferredOutCents > 0) {
            $paymentStatus = 'Paid';
            $paymentDate = $order->payment_date ?: Carbon::now()->format('Y-m-d H:i:s');
        } elseif ($totalPaidCents <= 0) {
            $paymentStatus = 'Pending';
            $paymentDate = null;
        } elseif ($totalPaidCents >= $totalDueCents) {
            $paymentStatus = 'Paid';
            $paymentDate = $order->payment_date ?: Carbon::now()->format('Y-m-d H:i:s');
        } else {
            $paymentStatus = 'Partial';
            $paymentDate = null;
        }

        $order->update([
            'paid_amount' => $totalPaidCents / 100,
            'payment_status' => $paymentStatus,
            'payment_date' => $paymentDate,
        ]);

        $order = $order->fresh();
        $order->load(['payments.createdBy', 'incomingBalanceTransfers.previousOrder', 'completedOutgoingBalanceTransfer.newOrder']);

        return $order;
    }

    protected function paymentResponse(Order $order)
    {
        $order->loadMissing(['payments.createdBy', 'incomingBalanceTransfers.previousOrder', 'completedOutgoingBalanceTransfer.newOrder']);

        $payments = $order->payments->map(function ($payment) {
            return [
                'id' => $payment->id,
                'order_id' => $payment->order_id,
                'amount' => (float) ($payment->amount ?? 0),
                'amount_formatted' => '$' . number_format((float) ($payment->amount ?? 0), 2),
                'payment_method' => $payment->payment_method ?: 'Cash',
                'payment_date' => $payment->payment_date
                    ? Carbon::parse($payment->payment_date)->format('Y-m-d H:i:s')
                    : ($payment->created_at ? Carbon::parse($payment->created_at)->format('Y-m-d H:i:s') : null),
                'payment_date_formatted' => $payment->payment_date
                    ? Carbon::parse($payment->payment_date)->format('d M Y, h:i A')
                    : ($payment->created_at ? Carbon::parse($payment->created_at)->format('d M Y, h:i A') : '---'),
                'note' => $payment->note ?: '',
                'created_by' => $payment->createdBy?->name ?: ($payment->createdBy?->phone ?: 'System'),
                'created_at' => $payment->created_at,
            ];
        });

        $totalDue = (float) $order->total_amount_due;
        $remAmount = $this->remainingPaymentCents($order) / 100;

        return [
            'message' => 'success',
            'status' => 200,
            'id' => $order->id,
            'invoice_number' => $order->invoice_number ?: '#' . $order->id,
            'total_price' => (float) ($order->total_price ?? 0),
            'total_price_formatted' => '$' . number_format((float) ($order->total_price ?? 0), 2),
            'previous_balance' => (float) ($order->previous_balance ?? 0),
            'previous_balance_formatted' => '$' . number_format((float) ($order->previous_balance ?? 0), 2),
            'total_amount_due' => $totalDue,
            'total_amount_due_formatted' => '$' . number_format($totalDue, 2),
            'paid_amount' => (float) ($order->paid_amount ?? 0),
            'paid_amount_formatted' => '$' . number_format((float) ($order->paid_amount ?? 0), 2),
            'remaining_amount' => $remAmount,
            'remaining_amount_formatted' => '$' . number_format($remAmount, 2),
            'payment_status' => $order->payment_status ?: 'Pending',
            'payment_date' => $order->payment_date,
            'is_transferred' => $order->isTransferred(),
            'transferred_out_amount' => (float) $order->transferred_out_amount,
            'transferred_to_invoice' => $order->completedOutgoingBalanceTransfer?->newOrder?->invoice_number,
            'transferred_to_order_id' => $order->completedOutgoingBalanceTransfer?->new_order_id,
            'payments' => $payments,
            'latest_payment_note' => (string) ($order->getLatestPaymentRecord()?->note ?? ''),
        ];
    }

    protected function recordInitialPayment(Order $order, float $amount, ?string $paymentMethod = null, ?string $paymentDate = null, ?string $note = null): void
    {
        $amountCents = $this->paymentCents($amount, 'partial_payment_amount');
        $existingPayment = OrderPayment::where('order_id', $order->id)
            ->orderBy('id', 'asc')->first();

        if ($amountCents <= 0) {
            if ($existingPayment && $order->payments()->count() === 1 && $order->payment_status === 'Pending') {
                $existingPayment->delete();
            }
            // A zero balance is settled even when no payment record is needed.
            $this->syncOrderPaymentState($order);
            return;
        }

        $totalDueCents = $this->paymentCents((float) ($order->total_price ?? 0) + (float) ($order->previous_balance ?? 0));
        if ($amountCents > $totalDueCents) {
            throw ValidationException::withMessages([
                'partial_payment_amount' => __('order.validation.partial_max'),
            ]);
        }

        $paymentData = [
            'order_id' => $order->id,
            'amount' => $amountCents / 100,
            'payment_method' => $paymentMethod ?: ($order->pay_way ?: 'Cash'),
            'payment_date' => $paymentDate
                ? Carbon::parse($paymentDate)->format('Y-m-d H:i:s')
                : ($order->order_date ? Carbon::parse($order->order_date)->format('Y-m-d H:i:s') : Carbon::now()->format('Y-m-d H:i:s')),
            'note' => filled($note) ? trim($note) : 'Initial partial payment.',
            'created_by' => Auth::id(),
        ];

        if ($existingPayment && $order->payments()->count() === 1) {
            $existingPayment->update($paymentData);
        } else {
            OrderPayment::create($paymentData);
        }

        $this->syncOrderPaymentState($order);
    }

    protected function formData(Order $order = null)
    {
        $shopId = old('shop_id', $order?->shop_id ?: (request('shop_id') ?: session('last_order_shop_id')));
        $shop = $shopId ? Shop::find($shopId) : null;

        if (!$shop) {
            $latestShopId = Order::latest('id')->value('shop_id');
            $shop = $latestShopId ? Shop::find($latestShopId) : null;
        }

        if (!$shop) {
            $shop = Shop::where('status', 1)->orderBy('id', 'asc')->first();
        }

        if (!$order) {
            $order = (object) [
                'id' => null,
                'shop' => $shop,
                'shop_id' => $shop?->id,
                'customer' => null,
                'customer_id' => null,
                'previous_balance' => 0,
                'orderDetails' => collect([]),
                'payments' => collect([]),
                'paid_amount' => 0,
                'remaining_amount' => 0,
                'payment_status' => 'Pending',
                'order_date' => Carbon::now()->format('Y-m-d'),
                'delivery_date' => null,
            ];
        }

        $recentOrders = Order::with(['customer'])
            ->withCount('orderDetails')
            ->when($shop?->id, function ($query) use ($shop) {
                $query->where('shop_id', $shop->id);
            })
            ->latest('id')
            ->take(10)
            ->get();

        if ($recentOrders->isEmpty()) {
            $recentOrders = Order::with(['customer'])
                ->withCount('orderDetails')
                ->latest('id')
                ->take(10)
                ->get();
        }

        if ($order instanceof Order && $order->shop_id && $order->relationLoaded('orderDetails')) {
            $productIds = $order->orderDetails
                ->where('type', 'product')
                ->pluck('product_id')
                ->filter()
                ->unique();

            if ($productIds->isNotEmpty()) {
                $stocks = StockOnHand::where('shop_id', $order->shop_id)
                    ->whereIn('product_id', $productIds)
                    ->pluck('current_stock', 'product_id');

                foreach ($order->orderDetails as $detail) {
                    if ($detail->type === 'product' && $detail->product_id) {
                        $stockVal = (float) ($stocks[$detail->product_id] ?? 0);
                        $stock = ((float) $stockVal == (int) $stockVal) ? (int) $stockVal : (float) $stockVal;
                        $detail->current_stock = $stock;
                        if ($detail->product) {
                            $detail->product->current_stock = $stock;
                        }
                    }
                }
            }
        }

        return [
            'id' => $order->id ?? '',
            'data' => $order,
            'order' => $order,
            'routeName' => $this->routeName,
            'selectedShop' => $shop,
            'recentOrders' => $recentOrders,
        ];
    }

    protected function payload(OrderRequest $req, Order $order)
    {
        $orderDate = $req->order_date;
        if ($orderDate) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($orderDate))) {
                $orderDate = trim($orderDate) . ' ' . Carbon::now()->format('H:i:s');
            }
            $orderDateFormatted = Carbon::parse($orderDate)->format('Y-m-d H:i:s');
        } else {
            $orderDateFormatted = Carbon::now()->format('Y-m-d H:i:s');
        }

        return [
            'customer_id' => $req->customer_id,
            'shop_id' => $req->shop_id,
            'order_date' => $orderDateFormatted,
            'delivery_date' => $req->delivery_date ?: null,
            // Recalculate from saved line items before recording any payment.
            'total_price' => 0,
            'total_discount' => 0,
            'total_commission' => 0,
            'pay_way' => $req->pay_way ?: ($order->pay_way ?: 'Cash'),
            'payment_status' => $order->payment_status ?: 'Pending',
        ];
    }

    protected function decodeCart(OrderRequest $req)
    {
        $regularCarts = !empty($req->dataCarts) ? json_decode($req->dataCarts) : [];
        if (!is_array($regularCarts)) {
            $regularCarts = [];
        }
        foreach ($regularCarts as $item) {
            if (!isset($item->is_bonus)) {
                $item->is_bonus = false;
            }
        }

        $bonusCarts = !empty($req->dataBonusCarts) ? json_decode($req->dataBonusCarts) : [];
        if (!is_array($bonusCarts)) {
            $bonusCarts = [];
        }
        foreach ($bonusCarts as $item) {
            $item->is_bonus = true;
            $item->product_type = 'product';
        }

        $allCarts = array_merge($regularCarts, $bonusCarts);

        if (count($allCarts) === 0) {
            throw ValidationException::withMessages([
                'dataCarts' => 'Shopping cart is required',
            ]);
        }

        foreach ($allCarts as $cart) {
            if (($cart->product_type ?? null) !== 'product') {
                continue;
            }
            $quantity = $cart->product_qty ?? null;
            $isBonus = !empty($cart->is_bonus);
            if ($isBonus) {
                if (!is_numeric($quantity) || (float) $quantity <= 0 || (float) $quantity > 9007199254740991) {
                    throw ValidationException::withMessages([
                        'dataBonusCarts' => __('order.validation.quantity_invalid'),
                    ]);
                }
            } else {
                // Match the form's positive safe-integer check before any order or stock changes.
                if (!is_numeric($quantity) || (float) $quantity < 1 || (float) $quantity > 9007199254740991
                    || floor((float) $quantity) !== (float) $quantity) {
                    throw ValidationException::withMessages([
                        'dataCarts' => __('order.validation.quantity_invalid'),
                    ]);
                }
            }
        }

        return $allCarts;
    }

    protected function createDetail(Order $order, $cart, ?OrderDetail $source = null)
    {
        $isBonus = !empty($cart->is_bonus);
        $type = $isBonus ? 'product' : ($cart->product_type ?? null);
        $productId = (int) ($cart->product_id ?? 0);
        $qty = $isBonus
            ? round((float) ($cart->product_qty ?? 0), 2)
            : max(1, (int) ($cart->product_qty ?? 1));
        $itemData = $cart->itemData ?? (object) [];
        $discount = $itemData->discount ?? 0;
        if ($discount === '') {
            $discount = 0;
        }

        if (!$isBonus && $type === 'service' && (!is_numeric($discount) || !is_finite((float) $discount) || (float) $discount < 0)) {
            throw ValidationException::withMessages([
                'dataCarts' => __('order.validation.discount_invalid'),
            ]);
        }

        if (!in_array($type, ['product', 'service']) || !$productId) {
            throw ValidationException::withMessages([
                $isBonus ? 'dataBonusCarts' : 'dataCarts' => 'Shopping cart item is invalid.',
            ]);
        }

        $shopItem = $type === 'service'
            ? ShopService::where('shop_id', $order->shop_id)->where('service_id', $productId)->first()
            : ShopProduct::where('shop_id', $order->shop_id)->where('product_id', $productId)->first();

        if (!$shopItem) {
            throw ValidationException::withMessages([
                $isBonus ? 'dataBonusCarts' : 'dataCarts' => 'Selected item does not belong to this shop.',
            ]);
        }

        if ($isBonus) {
            return OrderDetail::create([
                'order_id' => $order->id,
                'service_id' => null,
                'product_id' => $productId,
                'price' => 0,
                'original_price' => 0,
                'unit_price' => 0,
                'pricing_method' => 'bonus',
                'qty' => $qty,
                'type' => 'product',
                'is_bonus' => true,
                'point' => 0,
                'product_discount' => 0,
                'product_discount_type' => null,
                'service_discount' => 0,
                'service_discount_type' => null,
                'product_commission' => 0,
                'product_commission_type' => null,
                'service_commission' => 0,
                'service_commission_type' => null,
            ]);
        }

        $productPricing = $type === 'product'
            ? $this->productPricing($itemData, $shopItem, $source, $qty)
            : [];

        return OrderDetail::create(array_merge([
            'order_id' => $order->id,
            'service_id' => $type === 'service' ? $productId : null,
            'product_id' => $type === 'product' ? $productId : null,
            'price' => $itemData->price ?? $shopItem->price ?? 0,
            'qty' => $type === 'service' ? 1 : $qty,
            'type' => $type,
            'is_bonus' => false,
            'point' => $shopItem->point ?? 0,
            'product_discount' => $type === 'product' ? $discount : 0,
            'product_discount_type' => $type === 'product' ? ($itemData->discountType ?? null) : null,
            'service_discount' => $type === 'service' ? $discount : 0,
            'service_discount_type' => $type === 'service' ? ($itemData->discountType ?? null) : null,
            'product_commission' => $type === 'product' ? ($itemData->commission ?? 0) : 0,
            'product_commission_type' => $type === 'product' ? ($itemData->commissionType ?? 'usd') : null,
            'service_commission' => $type === 'service' ? ($itemData->commission ?? 0) : 0,
            'service_commission_type' => $type === 'service' ? ($itemData->commissionType ?? 'usd') : null,
        ], $productPricing));
    }

    protected function productPricing($itemData, ShopProduct $shopItem, ?OrderDetail $source, int $qty): array
    {
        $pricing = app(OrderPricing::class);
        $unit = $itemData->unitPrice ?? null;
        $normalizedUnit = is_string($unit) ? strtr(trim($unit), [
            '០' => '0', '១' => '1', '២' => '2', '៣' => '3', '៤' => '4',
            '៥' => '5', '៦' => '6', '៧' => '7', '៨' => '8', '៩' => '9',
        ]) : $unit;
        $normalizedUnit = is_string($normalizedUnit) ? str_replace(',', '.', $normalizedUnit) : $normalizedUnit;
        if ($source && $source->pricing_method === null
            && ($itemData->pricingMethod ?? null) !== OrderPricing::AUTOMATIC
            && is_numeric($normalizedUnit) && is_finite((float) $normalizedUnit)) {
            $legacyUnit = $pricing->legacyUnitPrice($source);
            // Preserve the historical rule and fractional-cent rounding until a price edit.
            if (abs((float) $normalizedUnit - $legacyUnit) <= max(1, abs($legacyUnit)) * PHP_FLOAT_EPSILON * 4) {
                return [
                    'price' => $source->price,
                    'product_discount' => $source->product_discount,
                    'product_discount_type' => $source->product_discount_type,
                    'original_price' => null,
                    'unit_price' => null,
                    'pricing_method' => null,
                ];
            }
        }

        if ($source && $source->pricing_method !== null && $source->pricing_method !== OrderPricing::AUTOMATIC) {
            throw ValidationException::withMessages([
                'dataCarts' => __('order.validation.pricing_reference_invalid'),
            ]);
        }
        $original = $source
            ? ($source->pricing_method === OrderPricing::AUTOMATIC ? $source->original_price : $source->price)
            : ($shopItem->price ?? $shopItem->product->price ?? null);
        $originalCents = $pricing->usdCents($original);
        if ($originalCents === null || $pricing->usdCents($itemData->originalPrice ?? null) !== $originalCents) {
            throw ValidationException::withMessages([
                'dataCarts' => __('order.validation.original_price_changed'),
            ]);
        }
        $amounts = $pricing->automaticAmounts($original, $unit, $qty);
        if ($amounts === null) {
            throw ValidationException::withMessages([
                'dataCarts' => __('order.validation.unit_price_invalid'),
            ]);
        }

        return [
            'price' => $amounts['price'],
            'product_discount' => $amounts['product_discount'],
            'product_discount_type' => 'usd',
            'original_price' => $amounts['original_price'],
            'unit_price' => $amounts['unit_price'],
            'pricing_method' => OrderPricing::AUTOMATIC,
        ];
    }

    protected function applyOrderEffects(Order $order)
    {
        $order->loadMissing('orderDetails');
        foreach ($order->orderDetails as $detail) {
            $this->applyDetailStock($order, $detail);
        }

        $this->adjustCustomerPoint($order, 1);
    }

    protected function reverseOrderEffects(Order $order, bool $includeBonus = true)
    {
        $order->loadMissing('orderDetails');
        foreach ($order->orderDetails as $detail) {
            if (!$includeBonus && !empty($detail->is_bonus)) {
                continue;
            }
            $this->reverseDetailStock($order, $detail);
        }

        $this->adjustCustomerPoint($order, -1);
    }

    protected function applyBonusStockDelta(Order $order, array $oldBonusByProduct, array $newBonusByProduct)
    {
        $allBonusProductIds = array_unique(array_merge(
            array_keys($oldBonusByProduct),
            array_keys($newBonusByProduct)
        ));

        foreach ($allBonusProductIds as $productId) {
            $oldQty = (float) ($oldBonusByProduct[$productId] ?? 0.0);
            $newQty = (float) ($newBonusByProduct[$productId] ?? 0.0);
            $diff = round($newQty - $oldQty, 2);

            if ($diff == 0.0) {
                continue;
            }

            $stockOnHand = StockOnHand::where('shop_id', $order->shop_id)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            if ($diff > 0.0) {
                // Additional deduction for increased bonus quantity or newly added bonus item
                if (!$stockOnHand || (float) $stockOnHand->current_stock < $diff) {
                    throw ValidationException::withMessages([
                        'dataBonusCarts' => 'Qty is limited or out of stock.',
                    ]);
                }

                $stockOnHand->update([
                    'current_stock' => (float) $stockOnHand->current_stock - $diff,
                    'request_by' => Auth::id(),
                    'request_by_type' => 'admin',
                ]);

                $stockOut = StockOut::create([
                    'product_id' => $productId,
                    'shop_id' => $order->shop_id,
                    'to_id' => $order->customer_id,
                    'qty' => $diff,
                    'type' => 'customer',
                    'status' => 1,
                    'remark' => 'Bonus item adjustment (Free)',
                    'request_by' => Auth::id(),
                    'request_by_type' => 'admin',
                ]);

                StockHistory::create([
                    'transfer_id' => $order->id,
                    'stock_id' => $stockOut->id,
                    'product_id' => $productId,
                    'current_stock' => (float) $stockOnHand->current_stock,
                    'stock_in' => 0,
                    'stock_out' => $diff,
                    'shop_id' => $order->shop_id,
                    'to_id' => $order->customer_id,
                    'qty' => $diff,
                    'type' => 'customer',
                    'transfer_type' => 'order',
                    'status' => 'stock_out',
                    'remark' => 'Bonus item adjustment (Free)',
                    'request_by' => Auth::id(),
                    'request_by_type' => 'admin',
                ]);
            } else {
                // Quantity decreased or item removed/reset: restore stock difference
                $restoreQty = abs($diff);
                if ($stockOnHand) {
                    $stockOnHand->update([
                        'current_stock' => (float) $stockOnHand->current_stock + $restoreQty,
                        'request_by' => Auth::id(),
                        'request_by_type' => 'admin',
                    ]);
                }

                StockHistory::create([
                    'transfer_id' => $order->id,
                    'stock_id' => null,
                    'product_id' => $productId,
                    'current_stock' => (float) ($stockOnHand ? $stockOnHand->current_stock : 0),
                    'stock_in' => $restoreQty,
                    'stock_out' => 0,
                    'shop_id' => $order->shop_id,
                    'to_id' => $order->customer_id,
                    'qty' => $restoreQty,
                    'type' => 'customer',
                    'transfer_type' => 'order',
                    'status' => 'stock_in',
                    'remark' => 'Bonus item adjustment return (Free)',
                    'request_by' => Auth::id(),
                    'request_by_type' => 'admin',
                ]);
            }
        }
    }

    protected function applyDetailStock(Order $order, OrderDetail $detail)
    {
        if ($detail->type !== 'product' || !$detail->product_id) {
            return;
        }

        $qty = $detail->is_bonus ? (float) ($detail->qty ?? 1) : (int) ($detail->qty ?? 1);
        $stockOnHand = StockOnHand::where('shop_id', $order->shop_id)
            ->where('product_id', $detail->product_id)
            ->lockForUpdate()
            ->first();

        if (!$stockOnHand || (float) $stockOnHand->current_stock < $qty) {
            throw ValidationException::withMessages([
                $detail->is_bonus ? 'dataBonusCarts' : 'dataCarts' => 'Qty is limited or out of stock.',
            ]);
        }

        $stockOnHand->update([
            'current_stock' => (float) $stockOnHand->current_stock - $qty,
            'request_by' => Auth::id(),
            'request_by_type' => 'admin',
        ]);

        $stockRemark = $detail->is_bonus ? 'Bonus item (Free)' : null;

        $stockOut = StockOut::create([
            'product_id' => $detail->product_id,
            'shop_id' => $order->shop_id,
            'to_id' => $order->customer_id,
            'qty' => $qty,
            'type' => 'customer',
            'status' => 1,
            'remark' => $stockRemark,
            'request_by' => Auth::id(),
            'request_by_type' => 'admin',
        ]);

        StockHistory::create([
            'transfer_id' => $order->id,
            'stock_id' => $stockOut->id,
            'product_id' => $detail->product_id,
            'current_stock' => (float) $stockOnHand->current_stock,
            'stock_in' => 0,
            'stock_out' => $qty,
            'shop_id' => $order->shop_id,
            'to_id' => $order->customer_id,
            'qty' => $qty,
            'type' => 'customer',
            'transfer_type' => 'order',
            'status' => 'stock_out',
            'remark' => $stockRemark,
            'request_by' => Auth::id(),
            'request_by_type' => 'admin',
        ]);
    }

    protected function reverseDetailStock(Order $order, OrderDetail $detail)
    {
        if ($detail->type !== 'product' || !$detail->product_id) {
            return;
        }

        $qty = $detail->is_bonus ? (float) ($detail->qty ?? 1) : (int) ($detail->qty ?? 1);
        $stockOnHand = StockOnHand::where('shop_id', $order->shop_id)
            ->where('product_id', $detail->product_id)
            ->lockForUpdate()
            ->first();

        if ($stockOnHand) {
            $stockOnHand->update([
                'current_stock' => (float) $stockOnHand->current_stock + $qty,
                'request_by' => Auth::id(),
                'request_by_type' => 'admin',
            ]);
        }

        $histories = StockHistory::where('transfer_id', $order->id)
            ->where('shop_id', $order->shop_id)
            ->where('product_id', $detail->product_id)
            ->where('status', 'stock_out')
            ->where('transfer_type', 'order')
            ->get();

        foreach ($histories as $history) {
            if ($history->stock_id) {
                $stockOut = StockOut::withTrashed()->find($history->stock_id);
                if ($stockOut) {
                    $stockOut->delete();
                }
            }

            $history->delete();
        }
    }

    protected function adjustCustomerPoint(Order $order, int $direction)
    {
        $point = (int) ($order->total_point ?? 0);
        $count = $order->orderDetails ? count($order->orderDetails) : 0;
        if (!$order->customer_id || !$order->shop_id || ($point === 0 && $count === 0)) {
            return;
        }

        $shop = $order->shop ?: Shop::find($order->shop_id);
        $lookup = [
            'shop_id' => $order->shop_id,
            'customer_id' => $order->customer_id,
        ];
        $customerPoint = $direction > 0
            ? CustomerPoint::firstOrCreate($lookup, [
                'brand_id' => $shop?->brand_id,
                'total_point' => 0,
                'total_receving_point' => 0,
                'used_point' => 0,
                'count_of_using_service' => 0,
            ])
            : CustomerPoint::where($lookup)->first();

        if (!$customerPoint) {
            return;
        }

        $customerPoint->update([
            'brand_id' => $customerPoint->brand_id ?: $shop?->brand_id,
            'total_point' => max(0, (int) $customerPoint->total_point + ($direction * $point)),
            'total_receving_point' => max(0, (int) $customerPoint->total_receving_point + ($direction * $point)),
            'used_point' => max(0, (int) $customerPoint->used_point + ($direction * $point)),
            'count_of_using_service' => max(0, (int) $customerPoint->count_of_using_service + ($direction * $count)),
        ]);
    }

    protected function nextInvoiceNumber()
    {
        return app(InvoiceService::class)->generateNextInvoiceNumber();
    }

    protected function normalizeOrderStatusTab($status)
    {
        $status = strtolower((string) $status);

        return match ($status) {
            '', '1', 'pending' => 'Pending',
            'partial' => 'Partial',
            'paid' => 'Paid',
            'rejected', 'cancel' => 'Rejected',
            'trash' => 'trash',
            'all', 'all_outstanding', 'all-outstanding' => 'all',
            default => null,
        };
    }

    protected function orderPaymentStatusForTab($status)
    {
        return match ($status) {
            'Pending', 'Partial', 'Paid' => $status,
            'Rejected' => 'Cancel',
            default => null,
        };
    }

    protected function normalizePaymentStatus($status)
    {
        $status = strtolower((string) $status);

        return match ($status) {
            'pending' => 'Pending',
            'partial' => 'Partial',
            'paid' => 'Paid',
            'cancel', 'rejected' => 'Cancel',
            default => null,
        };
    }

    public static function orderStatusLabel($status)
    {
        return match ($status) {
            'Paid' => __('order.status.paid'),
            'Partial' => __('order.status.partial'),
            'Cancel' => __('order.status.rejected'),
            'paid_through_transfer' => __('order.status.paid_through_transfer'),
            default => __('order.status.pending'),
        };
    }

    protected function dateRange(Request $req, $defaultToMonth = true)
    {
        if (!$defaultToMonth) {
            return [
                'from' => $req->from_date ?: '',
                'to' => $req->to_date ?: '',
            ];
        }

        $startDate = Carbon::now();

        return [
            'from' => $req->from_date ?: $startDate->copy()->firstOfMonth()->format('Y-m-d'),
            'to' => $req->to_date ?: $startDate->copy()->lastOfMonth()->format('Y-m-d'),
        ];
    }

    protected function decorateRows($rows)
    {
        foreach ($rows as $item) {
            $item->invoice_title = $item->invoice_number ?: '---';
            $item->shop_title = $item->shop?->name ?: '---';
            $item->customer_title = $this->customerTitle($item);
            $item->order_items_title = $this->orderItemsTitle($item);
            $item->payment_status_title = $this->paymentStatusBadge($item);
            $item->total_price_title = '$' . number_format((float) ($item->total_price ?? 0), 2);
            $item->previous_balance_title = '$' . number_format((float) ($item->previous_balance ?? 0), 2);
            $item->total_amount_due_title = '$' . number_format((float) ($item->total_amount_due ?? 0), 2);
            $item->paid_amount_title = '$' . number_format((float) ($item->paid_amount ?? 0), 2);
            $item->remaining_amount_title = '$' . number_format((float) ($item->remaining_amount ?? 0), 2);
            $item->total_commission_title = '$' . number_format((float) ($item->total_commission ?? 0), 2);
            $item->total_discount_title = '$' . number_format((float) ($item->total_discount ?? 0), 2);
            $item->can_reject = $item->payment_status === 'Pending' && (float) ($item->paid_amount ?? 0) <= 0 && !$item->isTransferred();
            $item->can_delete = in_array($item->payment_status, ['Pending', 'Cancel'], true) && (float) ($item->paid_amount ?? 0) <= 0 && !$item->isTransferred();
            $item->can_add_payment = ($item->payment_status !== 'Cancel' && (float) ($item->remaining_amount ?? 0) > 0 && !$item->isTransferred());
            $item->latest_payment_note = (string) ($item->getLatestPaymentRecord()?->note ?? '');
            $itemDate = $item->order_date;
            $item->order_date_title = $itemDate
                ? Carbon::parse($itemDate)->format('Y-m-d H:i')
                : '---';
        }
    }

    protected function customerTitle(Order $order)
    {
        $name = e($order->customer?->name ?: ($order->customer?->phone ?: __('order.walk_in_customer')));
        $phone = e($order->customer?->phone ?: '');

        $phoneHtml = $phone ? "<small class=\"customer-phone\"><i class=\"bx bx-phone\"></i>{$phone}</small>" : '';

        return "<div class=\"customer-cell\"><span class=\"customer-name\">{$name}</span>{$phoneHtml}</div>";
    }

    protected function orderItemsTitle(Order $order)
    {
        return self::renderOrderItems($order);
    }

    public static function renderOrderItems(Order $order)
    {
        $details = $order->orderDetails;
        if (!$details || $details->count() === 0) {
            return '<span class="text-muted">---</span>';
        }

        $totalCount = $details->count();
        $isService = fn($detail) => $detail->type === 'service';
        $getLabel = fn($detail) => $isService($detail) ? __('order.tab.service') : __('order.tab.product');
        $getTypeClass = fn($detail) => $isService($detail) ? 'order-item-type--service' : 'order-item-type--product';

        $renderSingleItem = function ($detail) use ($getLabel, $getTypeClass) {
            $name = e($detail->type === 'service' ? ($detail->service?->name ?: '---') : ($detail->product?->name ?: '---'));
            $isBonus = !empty($detail->is_bonus);
            $displayQty = OrderDetail::formatQuantity($detail->qty ?? 1);
            if ($isBonus) {
                $itemClass = 'order-table-item order-table-item--bonus';
                $itemIcon = '<i class="bx bx-gift order-item-icon order-item-icon--bonus"></i>';
                $typeBadge = '<span class="order-item-bonus-badge">' . e(__('order.bonus_item_label')) . '</span>';
            } else {
                $itemClass = 'order-table-item';
                $typeBadge = $detail->type === 'service'
                    ? '<span class="order-item-type order-item-type--service">' . e($getLabel($detail)) . '</span>'
                    : '';
                $itemIcon = $detail->type === 'service'
                    ? '<i class="bx bx-wrench order-item-icon order-item-icon--service"></i>'
                    : '<i class="bx bx-package order-item-icon"></i>';
            }

            return "
                <div class=\"{$itemClass}\">
                    {$itemIcon}
                    {$typeBadge}
                    <span class=\"order-item-name\" title=\"{$name}\">{$name}</span>
                    <span class=\"order-item-qty\">×{$displayQty}</span>
                </div>
            ";
        };

        if ($totalCount <= 2) {
            $html = '<div class="order-table-items">';
            foreach ($details as $detail) {
                $html .= $renderSingleItem($detail);
            }
            $html .= '</div>';
            return $html;
        }

        // More than 2 items: display first 2 items + "+N more" expand & hover preview
        $firstTwo = $details->take(2);
        $remaining = $details->slice(2);
        $remainingCount = $remaining->count();

        $moreText = "+{$remainingCount} " . __('order.more_items');
        $collapseText = __('order.collapse_items');
        $allItemsText = __('order.all_items');

        $html = '<div class="order-table-items" x-data="{ expanded: false }">';

        // First 2 items
        foreach ($firstTwo as $detail) {
            $html .= $renderSingleItem($detail);
        }

        // Collapsible remaining items
        $html .= '<div class="order-table-items-extra" x-show="expanded" x-cloak>';
        foreach ($remaining as $detail) {
            $html .= $renderSingleItem($detail);
        }
        $html .= '</div>';

        // "+N more" interactive wrapper
        $html .= "
            <div class=\"order-table-more-wrapper\">
                <button type=\"button\" class=\"order-items-more-btn\" @click.stop=\"expanded = !expanded\" title=\"{$moreText}\">
                    <span x-text=\"expanded ? '{$collapseText}' : '{$moreText}'\">{$moreText}</span>
                    <i class=\"bx\" :class=\"expanded ? 'bx-chevron-up' : 'bx-chevron-down'\"></i>
                </button>
                <div class=\"order-items-hover-popover\" x-show=\"!expanded\">
                    <div class=\"popover-header-title\">
                        <i class=\"bx bx-package\"></i>
                        <span>{$allItemsText} ({$totalCount})</span>
                    </div>
        ";

        foreach ($remaining as $detail) {
            $html .= $renderSingleItem($detail);
        }

        $html .= '</div></div></div>';

        return $html;
    }


    protected function paymentStatusBadge(Order $order)
    {
        if ($order->isTransferred()) {
            $label = __('order.status.paid_through_transfer');
            $date = $order->payment_date
                ? '<small class="text-muted">' . e(Carbon::parse($order->payment_date)->format('Y-m-d H:i')) . '</small>'
                : '';

            return '<span class="badge bg-success" style="margin-bottom:7px;" title="' . e(__('order.balance_transferred_notice_desc')) . '">' . e($label) . '</span>' . $date;
        }

        $status = $order->payment_status ?: 'Pending';
        $label = $this->orderStatusLabel($status);
        $class = match ($status) {
            'Paid' => 'bg-success',
            'Partial' => 'bg-info',
            'Cancel' => 'bg-danger',
            default => 'bg-warning',
        };
        $date = $order->payment_date
            ? '<small class="text-muted">' . e(Carbon::parse($order->payment_date)->format('Y-m-d H:i')) . '</small>'
            : '';

        return '<span class="badge ' . $class . '" style="margin-bottom:7px;">' . e($label) . '</span>' . $date;
    }
}
