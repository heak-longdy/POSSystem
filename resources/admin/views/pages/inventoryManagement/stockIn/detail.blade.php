@extends('admin::shared.layout')
@php
    $poDisplayNumber = $purchase->purchase_number ?: ($purchase->reference_no ?: (string) $purchase->id);
    $viewPageTitle = (__('stock_in.form.title.view') ?? 'Purchase Order Details') . ' - ' . $poDisplayNumber;
    $hasItemRemarks = $purchase->items->contains(fn ($it) => !empty($it->remark));
    $totalOrd = (float) $purchase->items->sum('qty');
    $totalRec = (float) $purchase->items->sum('qty_received');
    $pct = $totalOrd > 0 ? min(100, round(($totalRec / $totalOrd) * 100)) : 0;
    $remainingVal = (float) $purchase->remaining_amount;
@endphp

@section('layout')
    @include('admin::shared.header', ['header_name' => $viewPageTitle, 'customClass' => 'headerInForm'])

    <div class="content-wrapper po-detail-container" x-data="xPurchaseDetail">
        <div class="po-detail-inner">
            {{-- Breadcrumb Strip --}}
            <nav class="po-breadcrumb" aria-label="Breadcrumb">
                <a href="{!! route('admin-' . $routeName . '-list', 'all') !!}" class="po-breadcrumb-link">
                    <i class='bx bx-package'></i>
                    <span>{{ __('stock_in.title') ?? 'Purchase Stock In' }}</span>
                </a>
                <i class='bx bx-chevron-right po-breadcrumb-sep'></i>
                <span class="po-breadcrumb-current">{{ __('stock_in.form.title.view') ?? 'Purchase Order Details' }}</span>
                <i class='bx bx-chevron-right po-breadcrumb-sep'></i>
                <span class="po-breadcrumb-code">{{ $poDisplayNumber }}</span>
            </nav>

            {{-- Top Navigation & Hero Title Bar --}}
            <header class="po-detail-header-bar">
                <div class="po-detail-title-group">
                    <a href="{!! route('admin-' . $routeName . '-list', 'all') !!}" class="btn-back-circle" title="{{ __('global.action.back') ?? 'Back to Stock In list' }}">
                        <i class='bx bx-arrow-back'></i>
                    </a>
                    <div class="po-title-stack">
                        <span class="po-header-eyebrow">{{ __('stock_in.form.title.view') ?? 'Purchase Order Details' }}</span>
                        <div class="po-number-title">
                            <h2>{{ $poDisplayNumber }}</h2>
                            <span class="status-badge {{ match($purchase->order_status) {
                                'draft' => 'badge-draft',
                                'ordered' => 'badge-ordered',
                                'partial_received' => 'badge-partial',
                                'received' => 'badge-received',
                                'cancelled' => 'badge-cancelled',
                                default => 'badge-default'
                            } }}">
                                <!-- <span class="badge-dot"></span> -->
                                {{ $purchase->order_status_title }}
                            </span>
                            <span class="status-badge {{ match($purchase->payment_status) {
                                'unpaid' => 'badge-unpaid',
                                'partial' => 'badge-partial',
                                'paid' => 'badge-paid',
                                default => 'badge-default'
                            } }}">
                                <!-- <span class="badge-dot"></span> -->
                                {{ $purchase->payment_status_title }}
                            </span>
                            @if ($purchase->trashed())
                                <span class="status-badge badge-cancelled">
                                    <i class='bx bx-trash'></i>
                                    {{ __('stock_in.tab.trash') ?? 'Trash' }}
                                </span>
                            @endif
                        </div>
                        <div class="po-meta-subtitle">
                            <span class="po-meta-chip">
                                <i class='bx bx-calendar'></i>
                                {{ $purchase->created_date }}
                            </span>
                            <span class="po-meta-sep">&bull;</span>
                            <span class="po-meta-chip">
                                <i class='bx bx-user'></i>
                                {{ $purchase->created_by_title }}
                            </span>
                            @if ($purchase->shop?->name)
                                <span class="po-meta-sep">&bull;</span>
                                <span class="po-meta-chip">
                                    <i class='bx bx-building-house'></i>
                                    {{ $purchase->shop->name }}
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="po-detail-actions">
                    @if ($purchase->order_status !== 'received' && $purchase->order_status !== 'cancelled' && !$purchase->trashed() && \App\Support\AdminPermissions::allowsAction($routeName, 'full-receive'))
                        <button type="button" class="btn-po-action btn-full-receive" @click="markAsFullyReceived({{ $purchase }})" title="{{ __('stock_in.action.fully_received') ?? 'Fully Received' }}">
                            <i class='bx bx-check-double'></i>
                            <span>{{ __('stock_in.action.fully_received') ?? 'Fully Received' }}</span>
                        </button>
                    @endif

                    @if ($purchase->payment_status !== 'paid' && $purchase->order_status !== 'cancelled' && !$purchase->trashed())
                        @if (\App\Support\AdminPermissions::allowsAction($routeName, 'add-payment'))
                            <button type="button" class="btn-po-action btn-payment" @click="openPaymentModal()" title="{{ __('stock_in.button.add_payment') }}">
                                <i class='bx bx-credit-card-front'></i>
                                <span>{{ __('stock_in.button.add_payment') }}</span>
                            </button>
                        @endif
                        @if (\App\Support\AdminPermissions::allowsAction($routeName, 'paid'))
                            <button type="button" class="btn-po-action btn-mark-paid" @click="markAsPaid({{ $purchase }})" title="{{ __('stock_in.action.mark_as_paid') ?? 'Payment Status (Paid)' }}">
                                <i class='bx bx-check-circle'></i>
                                <span>{{ __('stock_in.action.mark_as_paid') ?? 'Payment Status (Paid)' }}</span>
                            </button>
                        @endif
                    @endif

                    @if (!$purchase->trashed() && $purchase->can_edit && \App\Support\AdminPermissions::allowsAction($routeName, 'edit'))
                        <a href="{!! route('admin-' . $routeName . '-edit', $purchase->id) !!}" class="btn-po-action btn-edit" title="{{ __('global.action.edit') }}">
                            <i class='bx bx-edit-alt'></i>
                            <span>{{ __('global.action.edit') }}</span>
                        </a>
                    @endif
                </div>
            </header>

            {{-- Financial & Fulfillment KPI Cards --}}
            <section class="po-kpi-grid">
                <div class="kpi-card kpi-card--total">
                    <div class="kpi-card-top">
                        <span class="kpi-label">{{ __('stock_in.table.total_amount') }}</span>
                        <span class="kpi-icon-badge kpi-icon--slate"><i class='bx bx-receipt'></i></span>
                    </div>
                    <span class="kpi-value kpi-value--dark">{{ $purchase->formatted_total_amount }}</span>
                    <span class="kpi-sub">
                        {{ __('stock_in.form.subtotal') }}: <strong>${{ number_format($purchase->subtotal, 2) }}</strong>
                    </span>
                </div>

                <div class="kpi-card kpi-card--paid">
                    <div class="kpi-card-top">
                        <span class="kpi-label">{{ __('stock_in.table.paid_amount') }}</span>
                        <span class="kpi-icon-badge kpi-icon--emerald"><i class='bx bx-check-shield'></i></span>
                    </div>
                    <span class="kpi-value kpi-value--emerald">{{ $purchase->formatted_paid_amount }}</span>
                    <span class="kpi-sub">{{ $purchase->payments->count() }} transaction(s)</span>
                </div>

                <div class="kpi-card kpi-card--due">
                    <div class="kpi-card-top">
                        <span class="kpi-label">{{ __('stock_in.table.remaining_amount') }}</span>
                        <span class="kpi-icon-badge {{ $remainingVal > 0 ? 'kpi-icon--rose' : 'kpi-icon--slate' }}">
                            <i class='bx bx-wallet'></i>
                        </span>
                    </div>
                    <span class="kpi-value {{ $remainingVal > 0 ? 'kpi-value--rose' : 'kpi-value--muted' }}">
                        {{ $purchase->formatted_remaining_amount }}
                    </span>
                    <span class="kpi-sub">{{ $purchase->payment_status_title }}</span>
                </div>

                <div class="kpi-card kpi-card--fulfill">
                    <div class="kpi-card-top">
                        <span class="kpi-label">Receiving Fulfillment</span>
                        <span class="kpi-icon-badge {{ $pct >= 100 ? 'kpi-icon--emerald' : 'kpi-icon--blue' }}">
                            <i class='bx bx-box'></i>
                        </span>
                    </div>
                    <div class="kpi-fulfill-row">
                        <span class="kpi-value {{ $pct >= 100 ? 'kpi-value--emerald' : 'kpi-value--blue' }}">{{ $pct }}%</span>
                        <span class="kpi-units-pill">{{ $totalRec }} / {{ $totalOrd }} units</span>
                    </div>
                    <div class="progress-bar-wrap">
                        <div class="progress-bar-fill {{ $pct >= 100 ? 'is-complete' : '' }}" style="width: {{ $pct }}%;"></div>
                    </div>
                </div>
            </section>

            {{-- Vendor, Destination & Tracking Info Grid --}}
            <section class="po-info-grid">
                <div class="info-card">
                    <div class="info-card-header">
                        <span class="info-icon-pill info-icon--blue"><i class='bx bx-store-alt'></i></span>
                        <h4>{{ __('stock_in.form.supplier') }}</h4>
                    </div>
                    <div class="info-card-body">
                        <div class="info-title">{{ $purchase->supplier?->name ?? '---' }}</div>
                        @if ($purchase->supplier?->phone || $purchase->supplier?->address)
                            <div class="info-meta-list">
                                @if ($purchase->supplier?->phone)
                                    <div class="info-item"><i class='bx bx-phone'></i> <span>{{ $purchase->supplier->phone }}</span></div>
                                @endif
                                @if ($purchase->supplier?->address)
                                    <div class="info-item"><i class='bx bx-map'></i> <span>{{ $purchase->supplier->address }}</span></div>
                                @endif
                            </div>
                        @else
                            <div class="info-empty-note">Supplier contact details not specified</div>
                        @endif
                    </div>
                </div>

                <div class="info-card">
                    <div class="info-card-header">
                        <span class="info-icon-pill info-icon--indigo"><i class='bx bx-building-house'></i></span>
                        <h4>{{ __('stock_in.form.shop') }}</h4>
                    </div>
                    <div class="info-card-body">
                        <div class="info-title">{{ $purchase->shop?->name ?? '---' }}</div>
                        @if ($purchase->shop?->phone || $purchase->shop?->address)
                            <div class="info-meta-list">
                                @if ($purchase->shop?->phone)
                                    <div class="info-item"><i class='bx bx-phone'></i> <span>{{ $purchase->shop->phone }}</span></div>
                                @endif
                                @if ($purchase->shop?->address)
                                    <div class="info-item"><i class='bx bx-map'></i> <span>{{ $purchase->shop->address }}</span></div>
                                @endif
                            </div>
                        @else
                            <div class="info-empty-note">Destination warehouse details not specified</div>
                        @endif
                    </div>
                </div>

                <div class="info-card">
                    <div class="info-card-header">
                        <span class="info-icon-pill info-icon--amber"><i class='bx bx-calendar-check'></i></span>
                        <h4>Dates &amp; Tracking</h4>
                    </div>
                    <div class="info-card-body">
                        <div class="info-kv-list">
                            <div class="info-row">
                                <span>{{ __('stock_in.table.id') }}</span>
                                <strong>{{ $purchase->id }}</strong>
                            </div>
                            <div class="info-row">
                                <span>{{ __('stock_in.table.date') ?? 'Order Date' }}</span>
                                <strong>{{ $purchase->created_date }}</strong>
                            </div>
                            <div class="info-row">
                                <span>{{ __('stock_in.table.expected_date') ?? 'Expected Delivery' }}</span>
                                <strong>{{ $purchase->expected_delivery_date ? \Carbon\Carbon::parse($purchase->expected_delivery_date)->format('d/M/Y') : 'Not set' }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            @if ($purchase->remark)
                <div class="po-remark-banner">
                    <span class="po-remark-icon"><i class='bx bx-note'></i></span>
                    <div class="po-remark-content">
                        <span class="po-remark-label">{{ __('stock_in.form.general_remark') ?? 'General Remark' }}</span>
                        <p>{{ $purchase->remark }}</p>
                    </div>
                </div>
            @endif

            {{-- Tabbed Section (Items, Goods Receipts, Payments) --}}
            <section class="po-tabs-card">
                <div class="po-tabs-nav" role="tablist">
                    <button type="button" class="tab-btn" :class="{ 'is-active': activeTab === 'items' }" @click="activeTab = 'items'" role="tab">
                        <i class='bx bx-list-ul'></i>
                        <span>{{ __('stock_in.form.items') }}</span>
                        <span class="tab-count-pill">{{ $purchase->items->count() }}</span>
                    </button>
                    <button type="button" class="tab-btn" :class="{ 'is-active': activeTab === 'receipts' }" @click="activeTab = 'receipts'" role="tab">
                        <i class='bx bx-receipt'></i>
                        <span>{{ __('stock_in.payment.receipt_history') }}</span>
                        <span class="tab-count-pill">{{ $purchase->receipts->count() }}</span>
                    </button>
                    <button type="button" class="tab-btn" :class="{ 'is-active': activeTab === 'payments' }" @click="activeTab = 'payments'" role="tab">
                        <i class='bx bx-dollar-circle'></i>
                        <span>{{ __('stock_in.payment.history_title') }}</span>
                        <span class="tab-count-pill">{{ $purchase->payments->count() }}</span>
                    </button>
                </div>

                {{-- Tab 1: Order Items Table --}}
                <div class="po-tab-content" x-show="activeTab === 'items'">
                    <div class="table-container">
                        <table class="detail-table">
                            <thead>
                                <tr>
                                    <th style="width: 54px; text-align: center;">#</th>
                                    <th>{{ __('stock_in.table.product') }}</th>
                                    <th style="text-align: right; width: 115px;">{{ __('stock_in.table.unit_cost') }}</th>
                                    <th style="text-align: center; width: 115px;">{{ __('stock_in.table.qty') }}</th>
                                    <th style="text-align: center; width: 120px;">{{ __('stock_in.table.qty_received') }}</th>
                                    <th style="text-align: center; width: 125px;">{{ __('stock_in.table.qty_remaining') }}</th>
                                    <th style="text-align: right; width: 130px;">{{ __('stock_in.table.subtotal') }}</th>
                                    @if ($hasItemRemarks)
                                        <th>{{ __('stock_in.table.remark') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($purchase->items as $idx => $item)
                                    <tr>
                                        <td style="text-align: center;">
                                            <span class="row-index-badge">{{ $idx + 1 }}</span>
                                        </td>
                                        <td>
                                            <div class="product-cell">
                                                <div class="product-thumb-wrap">
                                                    <img src="{{ $item->product_image }}" onerror="this.src='{{ asset('images/logo/default.png') }}'" alt="">
                                                </div>
                                                <div class="product-cell-meta">
                                                    <strong class="product-cell-name">{{ $item->product_name }}</strong>
                                                    @if ($item->category_title || $item->uom_title)
                                                        <div class="product-tags-row">
                                                            @if ($item->category_title)
                                                                <span class="product-meta-tag">{{ $item->category_title }}</span>
                                                            @endif
                                                            @if ($item->uom_title)
                                                                <span class="product-meta-tag is-uom">{{ $item->uom_title }}</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td style="text-align: right; font-weight: 600; color: #334155;">{{ $item->formatted_unit_cost }}</td>
                                        <td style="text-align: center; font-weight: 700; color: #0f172a;">{{ $item->qty }}</td>
                                        <td style="text-align: center;">
                                            <span class="badge-rec {{ $item->is_fully_received ? 'is-full' : ($item->qty_received > 0 ? 'is-part' : 'is-none') }}">
                                                {{ $item->qty_received }}
                                            </span>
                                        </td>
                                        <td style="text-align: center;">
                                            <span class="badge-rem {{ $item->remaining_qty > 0 ? 'is-due' : 'is-clear' }}">
                                                {{ $item->remaining_qty }}
                                            </span>
                                        </td>
                                        <td style="text-align: right; font-weight: 700; color: #0f172a;">
                                            {{ $item->formatted_subtotal }}
                                        </td>
                                        @if ($hasItemRemarks)
                                            <td style="color: #64748b;">{{ $item->remark ?: '---' }}</td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $hasItemRemarks ? 8 : 7 }}">
                                            <div class="empty-tab-state">
                                                <i class='bx bx-package'></i>
                                                <span>No items recorded on this Stock In.</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- Financial Summary Footer Box --}}
                    <div class="po-summary-footer">
                        <div class="po-summary-box">
                            <div class="po-summary-row">
                                <span>{{ __('stock_in.form.subtotal') }}</span>
                                <strong>${{ number_format($purchase->subtotal, 2) }}</strong>
                            </div>
                            @if ($purchase->discount_amount > 0)
                                <div class="po-summary-row is-discount">
                                    <span>{{ __('stock_in.form.discount') }}</span>
                                    <strong>-${{ number_format($purchase->discount_amount, 2) }}</strong>
                                </div>
                            @endif
                            @if ($purchase->tax_amount > 0)
                                <div class="po-summary-row">
                                    <span>{{ __('stock_in.form.tax') }}</span>
                                    <strong>+${{ number_format($purchase->tax_amount, 2) }}</strong>
                                </div>
                            @endif
                            @if ($purchase->shipping_cost > 0)
                                <div class="po-summary-row">
                                    <span>{{ __('stock_in.form.shipping') }}</span>
                                    <strong>+${{ number_format($purchase->shipping_cost, 2) }}</strong>
                                </div>
                            @endif
                            <div class="po-summary-row is-grand-total">
                                <span>{{ __('stock_in.form.grand_total') }}</span>
                                <strong>{{ $purchase->formatted_total_amount }}</strong>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Tab 2: Goods Receipts Log --}}
                <div class="po-tab-content" x-show="activeTab === 'receipts'" style="display: none;">
                    @if ($purchase->receipts->count() > 0)
                        <div class="receipts-timeline">
                            @foreach ($purchase->receipts as $rec)
                                <div class="receipt-item-card">
                                    <div class="receipt-header">
                                        <div class="receipt-header-left">
                                            <span class="receipt-icon"><i class='bx bx-check-shield'></i></span>
                                            <div>
                                                <strong class="receipt-number">{{ $rec->receipt_number }}</strong>
                                                <span class="receipt-meta-text">Received on {{ $rec->formatted_date }} by {{ $rec->received_by_title }}</span>
                                            </div>
                                        </div>
                                        @if ($rec->reference_no)
                                            <div class="receipt-ref-tag">
                                                <i class='bx bx-file'></i>
                                                Waybill: {{ $rec->reference_no }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="receipt-items-list">
                                        <table class="receipt-inner-table">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('stock_in.table.product') }}</th>
                                                    <th style="text-align: right;">Quantity Received</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($rec->items as $ri)
                                                    <tr>
                                                        <td>{{ $ri->product_name }}</td>
                                                        <td style="text-align: right; font-weight: 700; color: #059669;">+{{ $ri->qty_received }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if ($rec->remark)
                                        <div class="receipt-note"><i class='bx bx-comment-detail'></i> {{ $rec->remark }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="empty-tab-state">
                            <span class="empty-icon-circle"><i class='bx bx-box'></i></span>
                            <strong>No Goods Receipts Yet</strong>
                            <span>Items will appear here once marked as Fully Received.</span>
                        </div>
                    @endif
                </div>

                {{-- Tab 3: Payment History Ledger --}}
                <div class="po-tab-content" x-show="activeTab === 'payments'" style="display: none;">
                    @if ($purchase->payments->count() > 0)
                        @php
                            $canVoidPayment = !$purchase->trashed() && \App\Support\AdminPermissions::allowsAction($routeName, 'payment-delete');
                        @endphp
                        <div class="table-container">
                            <table class="detail-table">
                                <thead>
                                    <tr>
                                        <th style="width: 54px; text-align: center;">#</th>
                                        <th>{{ __('stock_in.payment.date') }}</th>
                                        <th style="text-align: right;">{{ __('stock_in.payment.amount_to_pay') }}</th>
                                        <th>{{ __('stock_in.payment.method') }}</th>
                                        <th>Recorded By</th>
                                        @if ($canVoidPayment)
                                            <th style="width: 64px; text-align: center;">Action</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($purchase->payments as $pidx => $pay)
                                        <tr>
                                            <td style="text-align: center;">
                                                <span class="row-index-badge">{{ $pidx + 1 }}</span>
                                            </td>
                                            <td style="color: #475569;">{{ $pay->formatted_date }}</td>
                                            <td style="text-align: right; font-weight: 700; color: #059669;">{{ $pay->formatted_amount }}</td>
                                            <td><span class="badge-pay-method">{{ $pay->payment_method_title }}</span></td>
                                            <td style="color: #475569;">{{ $pay->created_by_title }}</td>
                                            @if ($canVoidPayment)
                                                <td style="text-align: center;">
                                                    <button type="button" class="btn-void-pay" @click="voidPayment({{ $pay->id }}, '{{ $pay->payment_number }}')" title="Void Payment">
                                                        <i class='bx bx-trash'></i>
                                                    </button>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="empty-tab-state">
                            <span class="empty-icon-circle"><i class='bx bx-credit-card'></i></span>
                            <strong>No Payments Recorded</strong>
                            <span>Use Add Payment or Payment Status (Paid) above to record vendor payments.</span>
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- Add Payment Modal --}}
        <div class="modal-backdrop-custom" x-show="showPaymentModal" @click.self="closePaymentModal()" x-transition.opacity style="display: none;" x-cloak>
            <div class="modal-dialog-custom modal-dialog-md" @click.stop>
                <form @submit.prevent="submitPayment()">
                    <div class="modal-header-custom">
                        <div class="modal-title-wrap">
                            <h4>{{ __('stock_in.payment.modal_title') }} - {{ $poDisplayNumber }}</h4>
                            <span class="modal-subtitle">{{ __('stock_in.payment.subtitle') }}</span>
                        </div>
                        <button type="button" class="btn-close-modal" @click="closePaymentModal()" :disabled="submittingPayment">&times;</button>
                    </div>

                    <div class="modal-body-custom">
                        <div class="payment-balance-banner">
                            <span>{{ __('stock_in.payment.remaining_due') }}:</span>
                            <strong>${{ number_format($purchase->remaining_amount, 2) }}</strong>
                        </div>

                        <div class="row-2">
                            <div class="form-row">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
                                    <label style="margin-bottom: 0;">{{ __('stock_in.payment.amount_to_pay') }}<span class="req">*</span></label>
                                    <button type="button" class="btn-pay-full" @click="paymentForm.amount = '{{ $purchase->remaining_amount }}'">
                                        Pay Full
                                    </button>
                                </div>
                                <input type="number" step="0.01" min="0.01" max="{{ $purchase->remaining_amount }}" x-model="paymentForm.amount" required>
                            </div>
                            <div class="form-row">
                                <label>{{ __('stock_in.payment.date') }}<span class="req">*</span></label>
                                <input type="text" x-model="paymentForm.payment_date" x-ref="paymentDate" id="modal_payment_date" class="datepicker-input" autocomplete="off" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <label>{{ __('stock_in.payment.method') }}<span class="req">*</span></label>
                            <select x-model="paymentForm.payment_method" required>
                                <option value="cash">{{ __('stock_in.payment_method.cash') }}</option>
                                <option value="aba">ABA Pay</option>
                                <option value="bank_transfer">{{ __('stock_in.payment_method.bank_transfer') }}</option>
                                <option value="cheque">{{ __('stock_in.payment_method.cheque') }}</option>
                                <option value="other">{{ __('stock_in.payment_method.other') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="modal-footer-custom">
                        <button type="button" class="btn-modal-cancel" @click="closePaymentModal()" :disabled="submittingPayment">{{ __('global.button.cancel') }}</button>
                        <button type="submit" class="btn-modal-submit btn-submit-success" :disabled="submittingPayment">
                            <i class='bx bx-check'></i>
                            <span x-show="!submittingPayment">{{ __('stock_in.payment.confirm_payment') }}</span>
                            <span x-show="submittingPayment" style="display: none;">Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@stop

@section('script')
    <style>
        .content-wrapper.po-detail-container {
            flex: 1 1 auto !important;
            width: 100% !important;
            height: auto !important;
            min-height: 100% !important;
            max-height: none !important;
            display: block !important;
            position: relative !important;
            overflow: visible !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #f8fafc !important;
        }

        .po-detail-container .po-detail-inner {
            max-width: 1280px;
            margin: 0 auto;
            padding: 20px 28px 56px;
            box-sizing: border-box;
        }

        /* Breadcrumb */
        .po-detail-container .po-breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12.5px;
            color: #64748b;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }
        .po-detail-container .po-breadcrumb-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #2563eb;
            font-weight: 600;
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .po-detail-container .po-breadcrumb-link:hover {
            color: #1d4ed8;
            text-decoration: underline;
        }
        .po-detail-container .po-breadcrumb-sep {
            color: #cbd5e1;
            font-size: 15px;
        }
        .po-detail-container .po-breadcrumb-code {
            color: #0f172a;
            font-weight: 700;
        }

        /* Hero Header Card */
        .po-detail-container .po-detail-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
            margin-bottom: 18px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px 22px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        }
        .po-detail-container .po-detail-title-group {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
            flex: 1 1 380px;
        }
        .po-detail-container .btn-back-circle {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            color: #475569;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            text-decoration: none;
            transition: all 0.15s ease;
            flex-shrink: 0;
        }
        .po-detail-container .btn-back-circle:hover {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #2563eb;
        }
        .po-detail-container .po-title-stack {
            min-width: 0;
        }
        .po-detail-container .po-header-eyebrow {
            display: block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 3px;
        }
        .po-detail-container .po-number-title {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .po-detail-container .po-number-title h2 {
            margin: 0;
            font-size: 21px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.015em;
            line-height: 1.2;
        }
        .po-detail-container .po-meta-subtitle {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            font-size: 12.5px;
            color: #64748b;
            margin-top: 6px;
        }
        .po-detail-container .po-meta-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .po-detail-container .po-meta-chip i {
            font-size: 14px;
            color: #94a3b8;
        }
        .po-detail-container .po-meta-chip strong {
            color: #334155;
        }
        .po-detail-container .po-meta-sep {
            color: #cbd5e1;
        }

        /* Status Badges */
        .po-detail-container .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 11.5px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
        }
        .po-detail-container .status-badge .badge-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
            opacity: 0.85;
        }
        .po-detail-container .badge-draft { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .po-detail-container .badge-ordered { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
        .po-detail-container .badge-partial { background: #fffbeb; color: #d97706; border: 1px solid #fde68a; }
        .po-detail-container .badge-received { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .po-detail-container .badge-cancelled { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .po-detail-container .badge-unpaid { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .po-detail-container .badge-paid { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .po-detail-container .badge-default { background: #f8fafc; color: #64748b; border: 1px solid #e2e8f0; }

        /* Action Buttons (higher specificity than component.scss button:not(...)) */
        .po-detail-container .po-detail-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        .po-detail-container .po-detail-actions .btn-po-action {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            min-width: auto !important;
            height: 38px !important;
            line-height: 1 !important;
            padding: 0 14px !important;
            border-radius: 8px !important;
            font-size: 12.5px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            text-decoration: none !important;
            border: 1px solid transparent !important;
            transition: all 0.15s ease !important;
            white-space: nowrap !important;
            box-sizing: border-box !important;
        }
        .po-detail-container .po-detail-actions .btn-po-action i {
            font-size: 16px !important;
            line-height: 1 !important;
        }
        .po-detail-container .po-detail-actions .btn-full-receive {
            background: #eff6ff !important;
            color: #2563eb !important;
            border-color: #bfdbfe !important;
        }
        .po-detail-container .po-detail-actions .btn-full-receive:hover {
            background: #dbeafe !important;
            border-color: #93c5fd !important;
            color: #1d4ed8 !important;
        }
        .po-detail-container .po-detail-actions .btn-payment {
            background: #059669 !important;
            color: #ffffff !important;
            border-color: #059669 !important;
            box-shadow: 0 1px 2px rgba(5, 150, 105, 0.25);
        }
        .po-detail-container .po-detail-actions .btn-payment:hover {
            background: #047857 !important;
            border-color: #047857 !important;
        }
        .po-detail-container .po-detail-actions .btn-mark-paid {
            background: #ecfdf5 !important;
            color: #059669 !important;
            border-color: #a7f3d0 !important;
        }
        .po-detail-container .po-detail-actions .btn-mark-paid:hover {
            background: #d1fae5 !important;
            border-color: #6ee7b7 !important;
            color: #047857 !important;
        }
        .po-detail-container .po-detail-actions .btn-edit {
            background: #ffffff !important;
            color: #334155 !important;
            border-color: #cbd5e1 !important;
        }
        .po-detail-container .po-detail-actions .btn-edit:hover {
            background: #f8fafc !important;
            border-color: #94a3b8 !important;
            color: #0f172a !important;
        }

        /* KPI Cards */
        .po-detail-container .po-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 18px;
        }
        .po-detail-container .kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: box-shadow 0.15s ease, border-color 0.15s ease;
        }
        .po-detail-container .kpi-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        }
        .po-detail-container .kpi-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }
        .po-detail-container .kpi-label {
            font-size: 11.5px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .po-detail-container .kpi-icon-badge {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }
        .po-detail-container .kpi-icon--slate { background: #f1f5f9; color: #334155; }
        .po-detail-container .kpi-icon--emerald { background: #ecfdf5; color: #059669; }
        .po-detail-container .kpi-icon--rose { background: #fef2f2; color: #dc2626; }
        .po-detail-container .kpi-icon--blue { background: #eff6ff; color: #2563eb; }

        .po-detail-container .kpi-value {
            display: block;
            font-size: 24px;
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -0.02em;
            margin-bottom: 6px;
        }
        .po-detail-container .kpi-value--dark { color: #0f172a; }
        .po-detail-container .kpi-value--emerald { color: #059669; }
        .po-detail-container .kpi-value--rose { color: #dc2626; }
        .po-detail-container .kpi-value--blue { color: #2563eb; }
        .po-detail-container .kpi-value--muted { color: #475569; }

        .po-detail-container .kpi-sub {
            font-size: 12px;
            color: #64748b;
        }
        .po-detail-container .kpi-sub strong {
            color: #334155;
            font-weight: 600;
        }
        .po-detail-container .kpi-fulfill-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 8px;
        }
        .po-detail-container .kpi-units-pill {
            font-size: 11.5px;
            font-weight: 600;
            color: #475569;
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 9999px;
        }
        .po-detail-container .progress-bar-wrap {
            height: 7px;
            border-radius: 9999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-top: 6px;
        }
        .po-detail-container .progress-bar-fill {
            height: 100%;
            background: #2563eb;
            border-radius: 9999px;
            transition: width 0.3s ease;
        }
        .po-detail-container .progress-bar-fill.is-complete {
            background: #059669;
        }

        /* Info Cards Grid */
        .po-detail-container .po-info-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 18px;
        }
        .po-detail-container .info-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            display: flex;
            flex-direction: column;
        }
        .po-detail-container .info-card-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }
        .po-detail-container .info-card-header h4 {
            margin: 0;
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
        }
        .po-detail-container .info-icon-pill {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }
        .po-detail-container .info-icon--blue { background: #eff6ff; color: #2563eb; }
        .po-detail-container .info-icon--indigo { background: #eef2ff; color: #4f46e5; }
        .po-detail-container .info-icon--amber { background: #fffbeb; color: #d97706; }

        .po-detail-container .info-card-body {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        .po-detail-container .info-title {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 8px;
        }
        .po-detail-container .info-meta-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .po-detail-container .info-item {
            font-size: 12.5px;
            color: #475569;
            display: flex;
            align-items: flex-start;
            gap: 7px;
            line-height: 1.4;
        }
        .po-detail-container .info-item i {
            font-size: 15px;
            color: #94a3b8;
            margin-top: 1px;
            flex-shrink: 0;
        }
        .po-detail-container .info-empty-note {
            font-size: 12px;
            color: #94a3b8;
            font-style: italic;
        }
        .po-detail-container .info-kv-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .po-detail-container .info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 12.5px;
            color: #64748b;
            padding-bottom: 7px;
            border-bottom: 1px dashed #f1f5f9;
        }
        .po-detail-container .info-row:last-child {
            padding-bottom: 0;
            border-bottom: none;
        }
        .po-detail-container .info-row strong {
            color: #0f172a;
            font-weight: 600;
            text-align: right;
        }

        /* General Remark Strip */
        .po-detail-container .po-remark-banner {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #2563eb;
            border-radius: 12px;
            padding: 14px 18px;
            margin-bottom: 18px;
        }
        .po-detail-container .po-remark-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }
        .po-detail-container .po-remark-label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 2px;
        }
        .po-detail-container .po-remark-content p {
            margin: 0;
            font-size: 13px;
            color: #1e293b;
            line-height: 1.5;
        }

        /* Tabs Card */
        .po-detail-container .po-tabs-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .po-detail-container .po-tabs-nav {
            display: flex;
            align-items: stretch;
            gap: 4px;
            padding: 0 16px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
            overflow-x: auto;
        }
        .po-detail-container .po-tabs-nav button.tab-btn {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            min-width: auto !important;
            height: auto !important;
            line-height: 1.3 !important;
            padding: 14px 16px !important;
            margin: 0 0 -1px 0 !important;
            background: transparent !important;
            border: none !important;
            border-bottom: 2px solid transparent !important;
            border-radius: 0 !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            color: #64748b !important;
            cursor: pointer !important;
            transition: color 0.15s ease, border-color 0.15s ease !important;
        }
        .po-detail-container .po-tabs-nav button.tab-btn i {
            font-size: 16px;
            color: inherit;
        }
        .po-detail-container .po-tabs-nav button.tab-btn:hover {
            color: #0f172a !important;
        }
        .po-detail-container .po-tabs-nav button.tab-btn.is-active {
            color: #2563eb !important;
            border-bottom-color: #2563eb !important;
            background: transparent !important;
        }
        .po-detail-container .po-tabs-nav button.tab-btn .tab-count-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 9999px;
            background: #e2e8f0;
            color: #475569;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
        }
        .po-detail-container .po-tabs-nav button.tab-btn.is-active .tab-count-pill {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .po-detail-container .po-tab-content {
            padding: 20px 22px 24px;
        }
        .po-detail-container .table-container {
            overflow-x: auto;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .po-detail-container .detail-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        .po-detail-container .detail-table th {
            background: #f8fafc;
            color: #475569;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 12px 14px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            white-space: nowrap;
        }
        .po-detail-container .detail-table td {
            padding: 14px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }
        .po-detail-container .detail-table tbody tr:last-child td {
            border-bottom: none;
        }
        .po-detail-container .detail-table tbody tr:hover {
            background: #f8fafc;
        }
        .po-detail-container .row-index-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }
        .po-detail-container .product-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .po-detail-container .product-thumb-wrap {
            width: 42px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            overflow: hidden;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .po-detail-container .product-thumb-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .po-detail-container .product-cell-name {
            display: block;
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 3px;
        }
        .po-detail-container .product-tags-row {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .po-detail-container .product-meta-tag {
            display: inline-flex;
            align-items: center;
            padding: 1px 7px;
            border-radius: 5px;
            background: #f1f5f9;
            color: #475569;
            font-size: 11px;
            font-weight: 600;
        }
        .po-detail-container .product-meta-tag.is-uom {
            background: #eff6ff;
            color: #2563eb;
        }
        .po-detail-container .badge-rec {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
        }
        .po-detail-container .badge-rec.is-full { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .po-detail-container .badge-rec.is-part { background: #fffbeb; color: #d97706; border: 1px solid #fde68a; }
        .po-detail-container .badge-rec.is-none { background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0; }

        .po-detail-container .badge-rem {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 30px;
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
        }
        .po-detail-container .badge-rem.is-due { background: #fef2f2; color: #dc2626; }
        .po-detail-container .badge-rem.is-clear { background: #f1f5f9; color: #64748b; }

        /* Financial Summary Box under Table */
        .po-detail-container .po-summary-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 16px;
        }
        .po-detail-container .po-summary-box {
            width: 100%;
            max-width: 340px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 18px;
        }
        .po-detail-container .po-summary-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 13px;
            color: #475569;
            padding: 5px 0;
        }
        .po-detail-container .po-summary-row strong {
            color: #0f172a;
            font-weight: 700;
        }
        .po-detail-container .po-summary-row.is-discount,
        .po-detail-container .po-summary-row.is-discount strong {
            color: #059669;
        }
        .po-detail-container .po-summary-row.is-grand-total {
            margin-top: 6px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
            font-size: 14.5px;
            font-weight: 700;
            color: #0f172a;
        }
        .po-detail-container .po-summary-row.is-grand-total strong {
            font-size: 18px;
            font-weight: 800;
            color: #2563eb;
        }

        /* Receipts Timeline */
        .po-detail-container .receipts-timeline {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .po-detail-container .receipt-item-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px 18px;
            background: #f8fafc;
        }
        .po-detail-container .receipt-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }
        .po-detail-container .receipt-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .po-detail-container .receipt-number {
            display: block;
            font-size: 13.5px;
            color: #0f172a;
        }
        .po-detail-container .receipt-meta-text {
            display: block;
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        .po-detail-container .receipt-icon {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }
        .po-detail-container .receipt-ref-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 6px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            color: #475569;
        }
        .po-detail-container .receipt-inner-table {
            width: 100%;
            background: #ffffff;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            border-collapse: collapse;
            font-size: 12.5px;
            overflow: hidden;
        }
        .po-detail-container .receipt-inner-table th {
            background: #f1f5f9;
            color: #475569;
            font-weight: 600;
            text-align: left;
            padding: 9px 12px;
        }
        .po-detail-container .receipt-inner-table td {
            padding: 9px 12px;
            border-top: 1px solid #f1f5f9;
        }
        .po-detail-container .receipt-note {
            font-size: 12px;
            color: #475569;
            margin-top: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .po-detail-container .badge-pay-method {
            display: inline-flex;
            padding: 3px 9px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #334155;
            font-size: 11.5px;
            font-weight: 600;
        }
        .po-detail-container .receipt-link {
            color: #2563eb;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .po-detail-container .receipt-link:hover { text-decoration: underline; }
        .po-detail-container button.btn-void-pay {
            min-width: auto !important;
            width: 30px !important;
            height: 30px !important;
            padding: 0 !important;
            line-height: 1 !important;
            border-radius: 7px !important;
            border: 1px solid #fecaca !important;
            background: #fef2f2 !important;
            color: #ef4444 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            cursor: pointer !important;
            transition: all 0.15s ease;
        }
        .po-detail-container button.btn-void-pay:hover {
            background: #fee2e2 !important;
            color: #dc2626 !important;
        }

        .po-detail-container .empty-tab-state {
            text-align: center;
            padding: 44px 20px;
            color: #64748b;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            font-size: 13px;
        }
        .po-detail-container .empty-icon-circle {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            background: #f1f5f9;
            color: #94a3b8;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            margin-bottom: 4px;
        }
        .po-detail-container .empty-tab-state strong {
            color: #334155;
            font-size: 14px;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .po-detail-container .po-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .po-detail-container .po-info-grid {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 640px) {
            .po-detail-container .po-detail-inner {
                padding: 16px 14px 40px;
            }
            .po-detail-container .po-kpi-grid {
                grid-template-columns: 1fr;
            }
            .po-detail-container .po-detail-actions {
                justify-content: flex-start;
                width: 100%;
            }
        }

        /* Modals */
        .modal-backdrop-custom {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(15, 23, 42, 0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 99999;
            padding: 20px;
        }
        .modal-dialog-custom {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            pointer-events: auto !important;
            position: relative;
            z-index: 100000;
            animation: modalFadeInCustom 0.2s ease-out;
        }
        @keyframes modalFadeInCustom {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }
        .modal-dialog-custom.modal-dialog-md { max-width: 520px; }
        .po-detail-container .modal-dialog-custom .modal-header-custom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 20px;
            border-bottom: 1px solid #e2e8f0;
        }
        .po-detail-container .modal-dialog-custom .modal-title-wrap h4 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
        }
        .po-detail-container .modal-dialog-custom .modal-subtitle {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
            display: block;
        }
        .po-detail-container .modal-dialog-custom .btn-close-modal {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: auto;
            width: auto;
            height: auto;
            margin: 0;
            background: transparent;
            border: none;
            font-size: 22px;
            line-height: 1;
            color: #94a3b8;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 6px;
            transition: color 0.15s, background-color 0.15s;
        }
        .po-detail-container .modal-dialog-custom .btn-close-modal:hover {
            color: #1e293b;
            background: #f1f5f9;
        }
        .po-detail-container .modal-dialog-custom .btn-close-modal:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .po-detail-container .modal-dialog-custom .modal-body-custom {
            padding: 20px;
        }

        .po-detail-container .modal-dialog-custom .row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 14px;
        }
        .po-detail-container .modal-dialog-custom .form-row {
            display: flex;
            flex-direction: column;
            margin-bottom: 14px;
        }
        .po-detail-container .modal-dialog-custom .row-2 .form-row {
            margin-bottom: 0;
        }
        .po-detail-container .modal-dialog-custom .form-row:last-child {
            margin-bottom: 0;
        }
        .po-detail-container .modal-dialog-custom .form-row label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 5px;
        }
        .po-detail-container .modal-dialog-custom .form-row label .req {
            color: #ef4444;
            margin-left: 3px;
        }
        .po-detail-container .modal-dialog-custom .form-row input[type="text"],
        .po-detail-container .modal-dialog-custom .form-row input[type="number"],
        .po-detail-container .modal-dialog-custom .form-row select {
            height: 38px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            padding: 0 12px;
            font-size: 12.5px;
            color: #1e293b;
            background: #ffffff;
            width: 100%;
            box-sizing: border-box;
            transition: border-color 0.15s, box-shadow 0.15s;
            outline: none;
        }
        .po-detail-container .modal-dialog-custom .form-row input[type="text"]:focus,
        .po-detail-container .modal-dialog-custom .form-row input[type="number"]:focus,
        .po-detail-container .modal-dialog-custom .form-row select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
        }
        .po-detail-container .modal-dialog-custom .form-row input[type="file"] {
            font-size: 12px;
            color: #475569;
            width: 100%;
        }

        .po-detail-container .modal-dialog-custom .btn-pay-full {
            display: inline-flex;
            align-items: center;
            min-width: auto;
            width: auto;
            height: auto;
            margin: 0;
            padding: 0;
            font-size: 11.5px;
            line-height: 1.2;
            color: #2563eb;
            background: transparent;
            border: none;
            border-radius: 0;
            cursor: pointer;
            font-weight: 600;
            text-decoration: underline;
        }
        .po-detail-container .modal-dialog-custom .btn-pay-full:hover {
            color: #1d4ed8;
            background: transparent;
        }

        .po-detail-container .modal-dialog-custom .modal-footer-custom {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            padding: 14px 20px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            border-radius: 0 0 12px 12px;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-cancel {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: auto;
            height: 36px;
            line-height: 1.4;
            padding: 0 16px;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #475569;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s, border-color 0.15s, color 0.15s;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-cancel:hover {
            background: #f1f5f9;
            border-color: #94a3b8;
            color: #1e293b;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-cancel:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-submit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: auto;
            height: 36px;
            line-height: 1.4;
            padding: 0 18px;
            border-radius: 7px;
            border: none;
            background: #2563eb;
            color: #ffffff;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-submit i {
            font-size: 16px;
            line-height: 1;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-submit:hover {
            background: #1d4ed8;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-submit.btn-submit-success {
            background: #10b981;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-submit.btn-submit-success:hover {
            background: #059669;
        }
        .po-detail-container .modal-dialog-custom .btn-modal-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .po-detail-container .modal-dialog-custom .payment-balance-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            margin-bottom: 16px;
            color: #166534;
            font-size: 13px;
            font-weight: 500;
        }
        .po-detail-container .modal-dialog-custom .payment-balance-banner strong {
            font-size: 16px;
            color: #15803d;
        }

        #ui-datepicker-div.stock-in-datepicker-popup {
            z-index: 100005 !important;
        }
    </style>

    <script>
        function registerPurchaseDetailAlpine() {
            Alpine.data('xPurchaseDetail', () => ({
                activeTab: 'items',
                showPaymentModal: false,
                submittingPayment: false,
                successNoticeKey: 'stock-in-success-notice:{{ $purchase->id }}',
                paymentForm: {
                    amount: '{{ $purchase->remaining_amount }}',
                    payment_date: moment().locale('en').format('YYYY-MM-DD'),
                    payment_method: 'cash'
                },

                init() {
                    this.$nextTick(() => {
                        try {
                            const successNotice = sessionStorage.getItem(this.successNoticeKey);
                            if (successNotice) {
                                sessionStorage.removeItem(this.successNoticeKey);
                                this.notifySuccess(successNotice);
                            }
                        } catch (error) {
                            // Storage may be unavailable, so the notice could not be carried through navigation.
                        }
                    });
                },

                notifySuccess(message) {
                    if (window.iziToast && typeof window.iziToast.success === 'function') {
                        window.iziToast.success({
                            ...(window.property || {}),
                            title: 'Success',
                            message: message
                        });
                    } else if (window.toastr && typeof window.toastr.success === 'function') {
                        window.toastr.success(message);
                    }
                },

                refreshAfterSuccess(message, url) {
                    const workspace = window.MDI;
                    const tabKey = this.$root.closest('.workspace-tab-pane')?.getAttribute('data-tab-key') || workspace?.activeTabKey;
                    const tab = Array.isArray(workspace?.tabs)
                        ? workspace.tabs.find(item => item.key === tabKey)
                        : null;

                    if (tab && typeof workspace.fetchAndMountTab === 'function') {
                        this.notifySuccess(message);
                        this.$nextTick(() => workspace.fetchAndMountTab(tab));
                    } else if (workspace && typeof workspace.refreshTab === 'function') {
                        this.notifySuccess(message);
                        window.reloadData(url);
                    } else {
                        try {
                            sessionStorage.setItem(this.successNoticeKey, message);
                            window.location.href = url;
                        } catch (error) {
                            this.notifySuccess(message);
                            window.setTimeout(() => window.location.href = url, 2500);
                        }
                    }
                },

                closePaymentModal() {
                    const $input = this.$refs.paymentDate
                        ? $(this.$refs.paymentDate)
                        : $(this.$root).find('#modal_payment_date');
                    if ($input.length && typeof $.fn.datepicker === 'function') {
                        $input.datepicker('hide');
                    }
                    if (!this.submittingPayment) {
                        this.showPaymentModal = false;
                    }
                },

                openPaymentModal() {
                    this.paymentForm.amount = '{{ $purchase->remaining_amount }}';
                    this.paymentForm.payment_date = moment().locale('en').format('YYYY-MM-DD');

                    this.showPaymentModal = true;
                    this.$nextTick(() => {
                        const $input = this.$refs.paymentDate
                            ? $(this.$refs.paymentDate)
                            : $(this.$root).find('#modal_payment_date');
                        if ($input.length && typeof $.fn.datepicker === 'function') {
                            if ($input.hasClass('hasDatepicker')) {
                                $input.datepicker('destroy');
                            }
                            $input.datepicker({
                                dateFormat: 'yy-mm-dd',
                                changeMonth: true,
                                changeYear: true,
                                gotoCurrent: true,
                                yearRange: '-50:+10',
                                beforeShow: function(input, instance) {
                                    if (instance && instance.dpDiv) {
                                        instance.dpDiv.addClass('stock-in-datepicker-popup');
                                    } else {
                                        $('#ui-datepicker-div').addClass('stock-in-datepicker-popup');
                                    }
                                },
                                onClose: function(dateText, instance) {
                                    if (instance && instance.dpDiv) {
                                        instance.dpDiv.removeClass('stock-in-datepicker-popup');
                                    } else {
                                        $('#ui-datepicker-div').removeClass('stock-in-datepicker-popup');
                                    }
                                },
                                onSelect: (dateText) => {
                                    this.paymentForm.payment_date = dateText;
                                }
                            }).off('change.stockInPaymentDate').on('change.stockInPaymentDate', (e) => {
                                this.paymentForm.payment_date = e.target.value;
                            });
                            $input.datepicker('setDate', this.paymentForm.payment_date);
                        }
                    });
                },

                async submitPayment() {
                    if (this.submittingPayment) return;

                    if (!this.paymentForm.amount || Number(this.paymentForm.amount) <= 0) {
                        alert('Please enter a valid payment amount.');
                        return;
                    }

                    this.submittingPayment = true;

                    try {
                        const formData = new FormData();
                        formData.append('_token', '{{ csrf_token() }}');
                        formData.append('amount', this.paymentForm.amount);
                        formData.append('payment_date', this.paymentForm.payment_date);
                        formData.append('payment_method', this.paymentForm.payment_method);

                        const response = await fetch(`{{ url('admin/stock-in/payment') }}/{{ $purchase->id }}`, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json'
                            },
                            body: formData
                        });

                        const data = await response.json();

                        if (response.ok && (data.status === 200 || data.message === 'success' || !data.error)) {
                            const successMessage = data.message || @json(__('stock_in.message.payment_success') ?? 'Payment recorded successfully.');
                            this.submittingPayment = false;
                            this.closePaymentModal();
                            const detailUrl = `{{ route('admin-' . $routeName . '-view', $purchase->id) }}`;
                            this.refreshAfterSuccess(successMessage, detailUrl);
                        } else {
                            const errMsg = data.error || data.message || (data.errors ? Object.values(data.errors).flat().join('\n') : 'Failed to record payment.');
                            alert(errMsg);
                        }
                    } catch (e) {
                        console.error(e);
                        alert('An unexpected error occurred while recording payment.');
                    } finally {
                        this.submittingPayment = false;
                    }
                },

                voidPayment(paymentId, paymentNumber) {
                    if (!confirm(`Are you sure you want to void payment "${paymentNumber}"? Remaining balance will be restored.`)) {
                        return;
                    }

                    fetch(`/admin/stock-in/payment/delete/${paymentId}`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        }
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status === 200) {
                            window.location.reload();
                        } else {
                            alert(res.message || 'Failed to void payment');
                        }
                    })
                    .catch(() => alert('Network error while voiding payment'));
                },

                markAsFullyReceived(item) {
                    const poDisplay = item.purchase_number || (item.reference_no || `${item.id}`);
                    const message = `Are you sure you want to mark Purchase Order "<b>${poDisplay}</b>" as Fully Received?<br><small style="color:#2563eb;font-weight:600;display:block;margin-top:6px;">All remaining ordered items will be added to warehouse stock.</small>`;
                    if (this.$store && this.$store.confirmDialog) {
                        this.$store.confirmDialog.open({
                            data: {
                                message: message,
                                btnClose: `{{ __('global.cancel') }}`,
                                btnSave: `{{ __('stock_in.action.fully_received') ?? 'Fully Received' }}`,
                                item: item,
                                url: `{{ url('admin/stock-in/full-receive') }}/${item.id}`,
                                typeAction: 'full-receive',
                                digPosition: "posTop",
                                class: "deleteDialog",
                                icon: 'bx bx-check-double',
                                iconStyle: 'font-size: 55px; margin-bottom: 15px; border: 1px solid rgba(37, 99, 235, 0.8); color: rgb(37 99 235); border-radius: 50%; padding: 4px;',
                                btnSaveClass: 'bg-primary',
                                width: "22rem"
                            },
                            afterClosed: (result) => {
                                if (result) {
                                    this.refreshAfterSuccess(
                                        @json(__('stock_in.message.full_receive_success') ?? 'Purchase order marked as fully received and inventory updated successfully.'),
                                        `{{ route('admin-' . $routeName . '-view', $purchase->id) }}`
                                    );
                                }
                            }
                        });
                    } else if (confirm(`Mark Purchase Order "${poDisplay}" as Fully Received? All remaining items will be received into stock.`)) {
                        fetch(`{{ url('admin/stock-in/full-receive') }}/${item.id}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        }).then(r => r.json()).then(res => {
                            if (res.status === 200) {
                                this.refreshAfterSuccess(
                                    res.message || @json(__('stock_in.message.full_receive_success') ?? 'Purchase order marked as fully received and inventory updated successfully.'),
                                    `{{ route('admin-' . $routeName . '-view', $purchase->id) }}`
                                );
                            }
                            else alert(res.error || res.message || 'Failed to complete goods receipt.');
                        });
                    }
                },

                markAsPaid(item) {
                    const poDisplay = item.purchase_number || (item.reference_no || `${item.id}`);
                    const remainingText = item.formatted_remaining_amount || ('$' + Number(item.remaining_amount || 0).toFixed(2));
                    const message = `Are you sure you want to mark Purchase Order "<b>${poDisplay}</b>" as Paid?<br><small style="color:#10b981;font-weight:600;display:block;margin-top:6px;">Remaining balance to pay: ${remainingText}</small>`;
                    if (this.$store && this.$store.confirmDialog) {
                        this.$store.confirmDialog.open({
                            data: {
                                message: message,
                                btnClose: `{{ __('global.cancel') }}`,
                                btnSave: `{{ __('stock_in.action.mark_as_paid') ?? 'Payment Status (Paid)' }}`,
                                item: item,
                                url: `{{ url('admin/stock-in/update-payment-status') }}/${item.id}`,
                                postData: { payment_status: 'paid' },
                                typeAction: 'paid',
                                digPosition: "posTop",
                                class: "deleteDialog",
                                icon: 'bx bx-check-circle',
                                iconStyle: 'font-size: 55px; margin-bottom: 15px; border: 1px solid rgba(16, 185, 129, 0.8); color: rgb(16 185 129); border-radius: 50%; padding: 4px;',
                                btnSaveClass: 'bg-success',
                                width: "22rem"
                            },
                            afterClosed: (result) => {
                                if (result) {
                                    this.refreshAfterSuccess(
                                        @json(__('stock_in.message.paid_success') ?? 'Purchase order marked as paid successfully.'),
                                        `{{ route('admin-' . $routeName . '-view', $purchase->id) }}`
                                    );
                                }
                            }
                        });
                    } else if (confirm(`Mark Purchase Order "${poDisplay}" as Paid? Remaining balance: ${remainingText}`)) {
                        fetch(`{{ url('admin/stock-in/update-payment-status') }}/${item.id}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ payment_status: 'paid' })
                        }).then(r => r.json()).then(res => {
                            if (res.status === 200) {
                                this.refreshAfterSuccess(
                                    res.message || @json(__('stock_in.message.paid_success') ?? 'Purchase order marked as paid successfully.'),
                                    `{{ route('admin-' . $routeName . '-view', $purchase->id) }}`
                                );
                            }
                            else alert(res.error || res.message || 'Failed to update payment status.');
                        });
                    }
                }
            }));
        }

        if (window.Alpine) {
            registerPurchaseDetailAlpine();
        } else {
            document.addEventListener('alpine:init', registerPurchaseDetailAlpine);
        }
    </script>
@stop
