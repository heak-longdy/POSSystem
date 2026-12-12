@extends('admin::shared.layout')
@section('layout')
    @include('admin::pages.report.customerRemaining.styles')
    <style>
        .consolidated-product-report .filter-header-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; flex-wrap: wrap; gap: 10px; }
        .consolidated-product-report .preset-badge-group { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .consolidated-product-report .preset-btn { border: 1px solid #e2e8f0; background: #f8fafc; color: #475569; font-size: 12px; font-weight: 500; padding: 5px 12px; border-radius: 7px; cursor: pointer; transition: all 0.15s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
        .consolidated-product-report .preset-btn:hover { background: #e2e8f0; color: #1e293b; }
        .consolidated-product-report .preset-btn.active { background: #2563eb; color: #ffffff; border-color: #2563eb; }
        .consolidated-product-report .filter-date-input { position: relative; cursor: pointer; }
        .consolidated-product-report .filter-date-input input { padding-right: 36px; }
        .consolidated-product-report .filter-date-input .bx-calendar { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 18px; color: #64748b; pointer-events: none; }
        #ui-datepicker-div.consolidated-product-datepicker { z-index: 9999 !important; }
        #ui-datepicker-div.consolidated-product-payment-datepicker { z-index: 10050 !important; }

        .consolidated-product-report .filter-form-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
        }

        .consolidated-product-report .filter-form-grid > .filter-field-wrap {
            flex: 1 1 160px;
            min-width: 0;
        }

        .consolidated-product-report .filter-actions-wrap {
            display: flex;
            flex: 0 1 auto;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            height: auto;
            min-height: 43px;
            max-width: 100%;
        }

        .consolidated-product-report .filter-actions-wrap > .btn-filter-search,
        .consolidated-product-report .filter-actions-wrap > .btn-filter-reset {
            flex-shrink: 0;
            white-space: nowrap;
        }

        .consolidated-product-report .btn-filter-search {
            height: 43px !important;
            padding: 0 16px !important;
            background: #2563eb !important;
            color: #ffffff !important;
            border: none !important;
            border-radius: 7px !important;
            font-size: 12.5px !important;
            font-weight: 600 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            cursor: pointer !important;
            text-decoration: none !important;
            box-shadow: none !important;
            transform: none !important;
            transition: background 0.15s ease !important;
            line-height: 1 !important;
            white-space: nowrap !important;
        }

        .consolidated-product-report .btn-filter-search:hover {
            background: #1d4ed8 !important;
            border-color: transparent !important;
            box-shadow: none !important;
            transform: none !important;
        }

        .consolidated-product-report .btn-filter-search:active {
            background: #1e40af !important;
            transform: none !important;
            box-shadow: none !important;
        }

        .consolidated-product-report .btn-filter-search .bx {
            font-size: 18px !important;
            margin: 0 !important;
            line-height: 1 !important;
        }

        .consolidated-product-report .btn-filter-reset {
            height: 43px !important;
            padding: 0 14px !important;
            background: #f1f5f9 !important;
            color: #475569 !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 7px !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            cursor: pointer !important;
            text-decoration: none !important;
            box-shadow: none !important;
            transform: none !important;
            transition: all 0.15s ease !important;
            line-height: 1 !important;
            white-space: nowrap !important;
        }

        .consolidated-product-report .btn-filter-reset:hover {
            background: #e2e8f0 !important;
            color: #0f172a !important;
            border-color: #cbd5e1 !important;
            box-shadow: none !important;
            transform: none !important;
        }

        .consolidated-product-report .btn-filter-reset:active {
            background: #cbd5e1 !important;
            transform: none !important;
            box-shadow: none !important;
        }

        .consolidated-product-report .btn-filter-reset .bx {
            font-size: 18px !important;
            margin: 0 !important;
            line-height: 1 !important;
        }

        /* Detail Modal */
        .report-modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(4px);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .report-modal-card {
            background: #ffffff;
            border-radius: 14px;
            width: 100%;
            max-width: 1100px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            animation: modalFadeIn 0.2s ease-out;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.97); }
            to { opacity: 1; transform: scale(1); }
        }

        .report-modal-header {
            padding: 16px 22px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .report-modal-header h3 {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-close-report-modal {
            background: transparent !important;
            border: none !important;
            font-size: 24px !important;
            line-height: 1 !important;
            color: #94a3b8 !important;
            cursor: pointer !important;
            padding: 0 4px !important;
            min-width: unset !important;
        }

        .btn-close-report-modal:hover { color: #1e293b !important; }

        .report-modal-body {
            padding: 18px 22px;
            overflow-y: auto;
            flex: 1;
        }

        .modal-period-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .modal-summary-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
        }

        .modal-summary-box span {
            display: block;
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
        }

        .modal-summary-box strong {
            display: block;
            font-size: 16px;
            color: #1e293b;
            margin-top: 4px;
        }

        .report-modal-footer {
            padding: 12px 22px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .cpq-actions-group {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            flex-wrap: wrap;
        }

        .consolidated-product-report .btn-action-pay {
            background: #ecfdf5 !important;
            border: 1px solid #86efac !important;
            color: #047857 !important;
        }

        .consolidated-product-report .btn-action-pay:hover {
            background: #059669 !important;
            border-color: #059669 !important;
            color: #ffffff !important;
        }

        .consolidated-product-report .btn-action-history {
            background: #eff6ff !important;
            border: 1px solid #bfdbfe !important;
            color: #1d4ed8 !important;
        }

        .consolidated-product-report .btn-action-history:hover {
            background: #2563eb !important;
            border-color: #2563eb !important;
            color: #ffffff !important;
        }

        .consolidated-product-report .status-badge.unpaid {
            background: #fee2e2;
            color: #991b1b;
        }

        .cpq-payment-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .cpq-payment-field label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 6px;
        }

        .cpq-payment-field label span.req {
            color: #dc2626;
        }

        .cpq-payment-field .cpq-input,
        .cpq-payment-field textarea.cpq-input {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 0 12px;
            font-size: 12.5px;
            font-weight: 500;
            color: #0f172a;
            background: #ffffff;
            outline: none;
            box-sizing: border-box;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .cpq-payment-field input.cpq-input {
            height: 43px;
        }

        .cpq-payment-field textarea.cpq-input {
            padding: 10px 12px;
            resize: vertical;
        }

        .cpq-payment-field .cpq-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
        }

        .cpq-payment-field .select2Group {
            position: relative;
            width: 100%;
        }

        .cpq-payment-field .select2Group .select2.select2-container {
            width: 100% !important;
        }

        .cpq-payment-field .select2Group .select2-container .select2-selection--single {
            height: 43px !important;
            border-radius: 7px !important;
            border: 1px solid #cbd5e1 !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            padding: 0 10px !important;
            box-shadow: none !important;
        }

        .cpq-payment-field .select2Group .select2-container--open .select2-selection--single,
        .cpq-payment-field .select2Group .select2-container--focus .select2-selection--single {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12) !important;
        }

        .cpq-payment-field .select2Group .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #334155 !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            padding-left: 0 !important;
            padding-right: 28px !important;
        }

        .cpq-payment-field .select2Group .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 100% !important;
            top: 0 !important;
            right: 8px !important;
        }

        .cpq-payment-field .select2Group .select2Reset {
            position: absolute !important;
            top: 50% !important;
            right: 26px !important;
            transform: translateY(-50%) !important;
            cursor: pointer !important;
            z-index: 2 !important;
            display: flex !important;
            align-items: center !important;
        }

        .cpq-payment-field .select2Group .select2Reset[style*="display: none"],
        .cpq-payment-field .select2Group .select2Reset[style*="display:none"] {
            display: none !important;
        }

        .cpq-payment-field .select2Group .select2Reset svg {
            fill: #94a3b8 !important;
            width: 18px !important;
            height: 18px !important;
        }

        .cpq-payment-field .select2Group .select2Reset:hover svg {
            fill: #ef4444 !important;
        }

        .cpq-btn-partial {
            height: 40px;
            padding: 0 16px;
            border-radius: 7px;
            border: 1px solid #d97706;
            background: #f59e0b;
            color: #ffffff;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
        }

        .cpq-btn-partial:hover:not(:disabled) {
            background: #d97706;
        }

        .cpq-btn-full {
            height: 40px;
            padding: 0 16px;
            border-radius: 7px;
            border: 1px solid #047857;
            background: #059669;
            color: #ffffff;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
        }

        .cpq-btn-full:hover:not(:disabled) {
            background: #047857;
        }

        .cpq-btn-partial:disabled,
        .cpq-btn-full:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .cpq-alert-warning {
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 14px;
        }

        .cpq-alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 14px;
        }

        @media (max-width: 640px) {
            .cpq-payment-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
    @include('admin::shared.header', ['header_name' => __('consolidated_product_quantity.title')])
    <div class="content-wrapper customer-remaining-report consolidated-product-report" x-data="xConsolidatedProductQuantityReport">
        <div class="header box-shadow-bottom">
            <div class="header-tab">
                <div class="header-tab-wrapper">
                    <div class="menu-row"><div class="tabs">
                        <a href="{{ route('admin-' . $routeName . '-index', $filters) }}" class="tabActive" aria-current="page"><i class="bx bx-package"></i> {{ __('consolidated_product_quantity.tab') }}</a>
                    </div></div>
                </div>
                <div class="header-action-button">
                    @can('report-consolidated-product-quantity-excel')
                        <button type="button" class="btn-excel-export" @click="excel()" :disabled="exportLoading">
                            <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px">
                                <path d="M252.31-180Q222-180 201-201q-21-21-21-51.31v-78.46q0-12.77 8.62-21.38 8.61-8.62 21.38-8.62t21.38 8.62q8.62 8.61 8.62 21.38v78.46q0 4.62 3.85 8.46 3.84 3.85 8.46 3.85h455.38q4.62 0 8.46-3.85 3.85-3.84 3.85-8.46v-78.46q0-12.77 8.62-21.38 8.61-8.62 21.38-8.62t21.38 8.62q8.62 8.61 8.62 21.38v78.46Q780-222 759-201q-21 21-51.31 21H252.31ZM450-664.46l-76.92 76.92q-8.93 8.92-21.19 8.81-12.27-.12-21.58-9.43-8.69-9.3-9-21.07-.31-11.77 9-21.08l124.38-124.38q5.62-5.62 11.85-7.92 6.23-2.31 13.46-2.31t13.46 2.31q6.23 2.3 11.85 7.92l124.38 124.38q8.92 8.92 8.81 20.89-.12 11.96-8.81 21.26-9.31 9.31-21.38 9.62-12.08.31-21.39-9L510-664.46v306q0 12.77-8.62 21.38-8.61 8.62-21.38 8.62t-21.38-8.62q-8.62-8.61-8.62-21.38v-306Z"/>
                            </svg>
                            <span x-text="exportLoading ? @js(__('sales_report.excel.exporting')) : @js(__('global.button.export'))">{{ __('global.button.export') }}</span>
                        </button>
                    @endcan
                    <button type="button" s-click-link="{{ route('admin-' . $routeName . '-index', $filters) }}"><i class="bx bx-refresh"></i><span>{{ __('sales_report.button.reload') }}</span></button>
                </div>
            </div>
        </div>
        <div class="content-body" style="padding: 14px 20px 24px;">
            @if ($errors->any())
                <div class="report-error" role="alert">{{ $errors->first() }}</div>
            @endif
            <div class="report-filter-panel">
                <form x-ref="filterForm" method="GET" action="{{ route('admin-' . $routeName . '-index') }}">
                    @php
                        $today = \Carbon\CarbonImmutable::today();
                        $lastMonth = $today->subMonthNoOverflow();
                        $quickPresets = [
                            'today' => [$today, $today],
                            'yesterday' => [$today->subDay(), $today->subDay()],
                            'last_7_days' => [$today->subDays(6), $today],
                            'last_30_days' => [$today->subDays(29), $today],
                            'this_month' => [$today->startOfMonth(), $today->endOfMonth()],
                            'last_month' => [$lastMonth->startOfMonth(), $lastMonth->endOfMonth()],
                        ];
                    @endphp
                    <div class="filter-header-row">
                        <div class="preset-badge-group">
                            <span style="font-size: 12px; font-weight: 600; color: #64748b; margin-right: 4px;">{{ __('sales_report.presets.title') }}</span>
                            @foreach ($quickPresets as $preset => [$from, $to])
                                @php
                                    $presetDates = ['from_date' => $from->toDateString(), 'to_date' => $to->toDateString()];
                                    $isActive = $filters['from_date'] === $presetDates['from_date'] && $filters['to_date'] === $presetDates['to_date'];
                                @endphp
                                <a href="{{ route('admin-' . $routeName . '-index', array_merge($filters, $presetDates)) }}"
                                    class="preset-btn {{ $isActive ? 'active' : '' }}" @if ($isActive) aria-current="true" @endif>
                                    {{ __('sales_report.presets.' . $preset) }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                    <div class="filter-form-grid">
                        @foreach (['from_date' => 'fromDate', 'to_date' => 'toDate'] as $field => $ref)
                            <div class="filter-field-wrap" x-id="['cpq-{{ $field }}']">
                                <label :for="$id('cpq-{{ $field }}')">{{ __('consolidated_product_quantity.' . $field) }}</label>
                                <div class="filter-date-input" @click="$refs.{{ $ref }}.focus()">
                                    <input type="text" name="{{ $field }}" :id="$id('cpq-{{ $field }}')" x-ref="{{ $ref }}" class="filter-input" value="{{ $filters[$field] }}" placeholder="{{ __('sales_report.filter.placeholder_date') }}" autocomplete="off">
                                    <i class="bx bx-calendar" aria-hidden="true"></i>
                                </div>
                            </div>
                        @endforeach
                        @foreach (['shop_id' => ['shop', 'all_shops', $shops], 'category_id' => ['category', 'all_categories', $categories], 'product_id' => ['product', 'all_products', $products]] as $field => [$label, $placeholder, $options])
                            <div class="filter-field-wrap" x-id="['cpq-{{ $field }}']">
                                <label :for="$id('cpq-{{ $field }}')">{{ __('consolidated_product_quantity.' . $label) }}</label>
                                <div class="select2Group">
                                    <select name="{{ $field }}" :id="$id('cpq-{{ $field }}')" class="SelectField filter-select select2">
                                        <option value="">{{ __('consolidated_product_quantity.' . $placeholder) }}</option>
                                        @foreach ($options as $option)
                                            <option value="{{ $option->id }}" @selected(($filters[$field] ?? '') == $option->id)>{{ $option->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="select2Reset" x-show="filterValues.{{ $field }}" @click.stop="resetFilter('{{ $field }}')" @keydown.enter.prevent="resetFilter('{{ $field }}')" role="button" tabindex="0" aria-label="{{ __('global.button.reset') }}" style="display: none;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                        <div class="filter-field-wrap" x-id="['cpq-payment_status']">
                            <label :for="$id('cpq-payment_status')">{{ __('consolidated_product_quantity.payment_status_label') }}</label>
                            <div class="select2Group">
                                <select name="payment_status" :id="$id('cpq-payment_status')" class="SelectField filter-select select2">
                                    <option value="">{{ __('consolidated_product_quantity.all_payment_statuses') }}</option>
                                    @foreach (['unpaid' => 'status_unpaid', 'partial' => 'status_partial', 'paid' => 'status_paid'] as $statusValue => $statusKey)
                                        <option value="{{ $statusValue }}" @selected(($filters['payment_status'] ?? '') === $statusValue)>{{ __('consolidated_product_quantity.' . $statusKey) }}</option>
                                    @endforeach
                                </select>
                                <div class="select2Reset" x-show="filterValues.payment_status" @click.stop="resetFilter('payment_status')" @keydown.enter.prevent="resetFilter('payment_status')" role="button" tabindex="0" aria-label="{{ __('global.button.reset') }}" style="display: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                </div>
                            </div>
                        </div>
                        <div class="filter-field-wrap" x-id="['cpq-search']">
                            <label :for="$id('cpq-search')">{{ __('consolidated_product_quantity.search') }}</label>
                            <input type="text" :id="$id('cpq-search')" class="filter-input" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('consolidated_product_quantity.search_placeholder') }}">
                        </div>
                        <div class="filter-actions-wrap">
                            <button type="submit" class="btn-filter-search"><i class="bx bx-search"></i><span>{{ __('sales_report.button.filter') }}</span></button>
                            <a href="{{ route('admin-' . $routeName . '-index') }}" class="btn-filter-reset"><i class="bx bx-reset"></i><span>{{ __('sales_report.button.reset') }}</span></a>
                        </div>
                    </div>
                </form>
            </div>
            <div class="kpi-grid">
                @foreach (['product_count' => ['bx-package', 'indigo'], 'order_count' => ['bx-receipt', 'primary'], 'total_quantity' => ['bx-bar-chart-alt-2', 'success'], 'shop_count' => ['bx-store', 'warning']] as $key => [$icon, $color])
                    <div class="kpi-card"><div class="kpi-icon-wrap {{ $color }}"><i class="bx {{ $icon }}"></i></div><div class="kpi-info">
                        <div class="kpi-title">{{ __('consolidated_product_quantity.' . $key) }}</div>
                        <div class="kpi-value">{{ number_format($summary->$key ?? 0) }}</div>
                    </div></div>
                @endforeach
                @php
                    $summaryIncome = (float) ($summary->total_income_amount ?? 0);
                    $summaryPaid = (float) ($summary->total_paid_amount ?? 0);
                    $summaryOutstanding = (float) ($summary->outstanding_balance ?? 0);
                @endphp
                <div class="kpi-card"><div class="kpi-icon-wrap primary"><i class="bx bx-dollar-circle"></i></div><div class="kpi-info">
                    <div class="kpi-title">{{ __('consolidated_product_quantity.total_income_amount') }}</div>
                    <div class="kpi-value text-primary">{{ $summaryIncome < 0 ? '-$' . number_format(abs($summaryIncome), 2) : '$' . number_format($summaryIncome, 2) }}</div>
                </div></div>
                <div class="kpi-card"><div class="kpi-icon-wrap success"><i class="bx bx-check-circle"></i></div><div class="kpi-info">
                    <div class="kpi-title">{{ __('consolidated_product_quantity.total_paid_amount') }}</div>
                    <div class="kpi-value text-success">${{ number_format($summaryPaid, 2) }}</div>
                </div></div>
                <div class="kpi-card"><div class="kpi-icon-wrap danger"><i class="bx bx-time-five"></i></div><div class="kpi-info">
                    <div class="kpi-title">{{ __('consolidated_product_quantity.outstanding_balance') }}</div>
                    <div class="kpi-value {{ $summaryOutstanding > 0 ? 'text-danger' : '' }}">${{ number_format($summaryOutstanding, 2) }}</div>
                </div></div>
            </div>
            <p class="report-description">{{ __('consolidated_product_quantity.description') }}</p>
            <div class="report-table-card">
                <div class="table-custom-header">
                    <h4><i class="bx bx-package"></i>{{ __('consolidated_product_quantity.title') }}</h4>
                    <span class="report-count">{{ __('customer_remaining_report.results', ['from' => $rows->firstItem() ?? 0, 'to' => $rows->lastItem() ?? 0, 'total' => number_format($rows->total())]) }}</span>
                </div>
                <div class="table-responsive-custom">
                    <table class="report-data-table">
                        <thead><tr>
                            <th scope="col" class="text-center">{{ __('global.table.no') }}</th>
                            @foreach (['product_code', 'product_name', 'category_name', 'uom_name', 'order_count', 'total_quantity', 'total_amount', 'total_income_amount', 'total_paid_amount', 'outstanding_balance'] as $key)
                                <th scope="col" class="{{ in_array($key, ['order_count', 'total_quantity', 'total_amount', 'total_income_amount', 'total_paid_amount', 'outstanding_balance']) ? 'text-right' : '' }}">{{ __('consolidated_product_quantity.' . $key) }}</th>
                            @endforeach
                            <th scope="col" class="text-center">{{ __('consolidated_product_quantity.payment_status_label') }}</th>
                            <th scope="col" class="text-center d-print-none">{{ __('consolidated_product_quantity.actions') }}</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($rows as $row)
                                @php
                                    $rowIncome = (float) ($row->total_income_amount ?? 0);
                                    $rowPaid = (float) ($row->total_paid_amount ?? 0);
                                    $rowOutstanding = (float) ($row->outstanding_balance ?? max(0, $rowIncome - $rowPaid));
                                    $rowStatus = $row->payment_status ?? ($rowPaid <= 0 ? 'unpaid' : ($rowOutstanding <= 0 && $rowIncome > 0 ? 'paid' : 'partial'));
                                    $rowStatusLabel = match ($rowStatus) {
                                        'paid' => __('consolidated_product_quantity.status_paid'),
                                        'partial' => __('consolidated_product_quantity.status_partial'),
                                        default => __('consolidated_product_quantity.status_unpaid'),
                                    };
                                    $overlapScope = $row->overlapping_settlement ?? null;
                                    $rowPayload = [
                                        'product_id' => $row->product_id,
                                        'product_code' => $row->product_code ?: '—',
                                        'product_name' => $row->product_name ?: __('consolidated_product_quantity.unknown_product', ['id' => $row->product_id]),
                                        'total_income_amount' => $rowIncome,
                                        'total_paid_amount' => $rowPaid,
                                        'outstanding_balance' => $rowOutstanding,
                                        'payment_status' => $rowStatus,
                                        'overlapping_settlement' => $overlapScope,
                                    ];
                                @endphp
                                <tr>
                                    <td class="text-center">{{ $rows->firstItem() + $loop->index }}</td>
                                    <td>{{ $row->product_code ?: '—' }}</td>
                                    <td class="report-name">{{ $row->product_name ?: __('consolidated_product_quantity.unknown_product', ['id' => $row->product_id]) }}</td>
                                    <td>{{ $row->category_name ?: '—' }}</td>
                                    <td>{{ $row->uom_name ?: '—' }}</td>
                                    <td class="text-right">{{ number_format($row->order_count) }}</td>
                                    <td class="text-right font-weight-bold">{{ number_format($row->total_quantity) }}</td>
                                    <td class="text-right font-weight-bold">${{ number_format($row->total_amount, 2) }}</td>
                                    <td class="text-right font-weight-bold">{{ $rowIncome < 0 ? '-$' . number_format(abs($rowIncome), 2) : '$' . number_format($rowIncome, 2) }}</td>
                                    <td class="text-right font-weight-bold text-success">${{ number_format($rowPaid, 2) }}</td>
                                    <td class="text-right font-weight-bold {{ $rowOutstanding > 0 ? 'text-danger' : 'text-muted' }}">${{ number_format($rowOutstanding, 2) }}</td>
                                    <td class="text-center">
                                        <span class="status-badge {{ $rowStatus }}">{{ $rowStatusLabel }}</span>
                                    </td>
                                    <td class="text-center d-print-none">
                                        <div class="cpq-actions-group">
                                            <button type="button" class="btn-drilldown" @click="openDetailsModal({{ $row->product_id ?: 'null' }})">
                                                <i class="bx bx-detail"></i>
                                                <span>{{ __('consolidated_product_quantity.view_details') }}</span>
                                            </button>
                                            @can('report-consolidated-product-quantity-payment')
                                                @if ($rowOutstanding > 0)
                                                    <button type="button" class="btn-drilldown btn-action-pay" @click='openPaymentModal(@json($rowPayload))'>
                                                        <i class="bx bx-dollar-circle"></i>
                                                        <span>{{ __('consolidated_product_quantity.payment.record_payment') }}</span>
                                                    </button>
                                                @endif
                                            @endcan
                                            @if ($rowPaid > 0 || !empty($row->settlement_id))
                                                <button type="button" class="btn-drilldown btn-action-history" @click='openHistoryModal(@json($rowPayload))'>
                                                    <i class="bx bx-history"></i>
                                                    <span>{{ __('consolidated_product_quantity.payment.history') }}</span>
                                                </button>
                                            @endif
                                            @if ($overlapScope)
                                                <button type="button" class="btn-drilldown btn-action-history" @click='openHistoryModal(@json($rowPayload), @json($overlapScope))'>
                                                    <i class="bx bx-history"></i>
                                                    <span>{{ __('consolidated_product_quantity.payment.view_conflicting_history') }}</span>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="13"><div class="empty-placeholder"><i class="bx bx-package"></i><p>{{ __('consolidated_product_quantity.empty') }}</p></div></td></tr>
                            @endforelse
                        </tbody>
                        <tfoot><tr><td colspan="5">{{ __('consolidated_product_quantity.total') }}</td><td class="text-right">{{ number_format($summary->order_count ?? 0) }}</td><td class="text-right">{{ number_format($summary->total_quantity ?? 0) }}</td><td class="text-right">${{ number_format($summary->total_amount ?? 0, 2) }}</td><td class="text-right font-weight-bold">{{ $summaryIncome < 0 ? '-$' . number_format(abs($summaryIncome), 2) : '$' . number_format($summaryIncome, 2) }}</td><td class="text-right font-weight-bold text-success">${{ number_format($summaryPaid, 2) }}</td><td class="text-right font-weight-bold {{ $summaryOutstanding > 0 ? 'text-danger' : 'text-muted' }}">${{ number_format($summaryOutstanding, 2) }}</td><td></td><td class="d-print-none"></td></tr></tfoot>
                    </table>
                </div>
                @include('admin::pages.report.customerRemaining.pagination', ['paginator' => $rows])
            </div>
            <p class="report-note">{{ __('consolidated_product_quantity.order_count_note') }}</p>
        </div>
        <template x-if="exportLoading"><div class="loadingFullSizeLayout"><div class="loading loadingSubmit"><span id="spinner"></span><label>{{ __('order.export_excel') }}</label></div></div></template>

        <!-- Detail Modal -->
        <template x-if="showDetailsModal">
            <div class="report-modal-backdrop" @click.self="closeDetailsModal()">
                <div class="report-modal-card">
                    <div class="report-modal-header">
                        <h3>
                            <i class="bx bx-detail text-primary"></i>
                            <span>{{ __('consolidated_product_quantity.order_item_details') }}</span>
                        </h3>
                        <button type="button" class="btn-close-report-modal" @click="closeDetailsModal()">&times;</button>
                    </div>

                    <div class="report-modal-body">
                        <template x-if="detailsLoading">
                            <div style="padding: 40px; text-align: center;">
                                <div class="loading loadingSubmit" style="position: static; transform: none; display: inline-block;">
                                    <span id="spinner"></span>
                                    <label>{{ __('sales_report.excel.exporting') }}</label>
                                </div>
                            </div>
                        </template>

                        <template x-if="!detailsLoading && detailsData">
                            <div>
                                <div class="modal-period-summary">
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.from_date') }}</span>
                                        <strong x-text="detailsData.filters.from_date || '—'"></strong>
                                    </div>
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.to_date') }}</span>
                                        <strong x-text="detailsData.filters.to_date || '—'"></strong>
                                    </div>
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.product_count') }}</span>
                                        <strong x-text="detailsData.rows.total ? Number(detailsData.rows.total).toLocaleString() : '0'"></strong>
                                    </div>
                                </div>

                                <div class="table-responsive-custom">
                                    <table class="report-data-table">
                                        <thead>
                                            <tr>
                                                <th scope="col" class="text-center">{{ __('global.table.no') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.invoice_number') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.order_date') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.shop') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.product_code') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.product_name') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.category_name') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.uom_name') }}</th>
                                                <th scope="col" class="text-right">{{ __('consolidated_product_quantity.quantity') }}</th>
                                                <th scope="col" class="text-right">{{ __('consolidated_product_quantity.unit_price') }}</th>
                                                <th scope="col" class="text-right">{{ __('consolidated_product_quantity.total_amount') }}</th>
                                                <th scope="col" class="text-right">{{ __('consolidated_product_quantity.total_income_amount') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(item, index) in detailsData.rows.data" :key="item.id">
                                                <tr>
                                                    <td class="text-center" x-text="(detailsData.rows.from || 1) + index"></td>
                                                    <td>
                                                        @can('order-view')
                                                            <a class="report-link" :href="'{{ url('admin/order/detail') }}/' + item.order_id" x-text="item.invoice_number || ('00000' + item.order_id).slice(-5)"></a>
                                                        @else
                                                            <span x-text="item.invoice_number || ('00000' + item.order_id).slice(-5)"></span>
                                                        @endcan
                                                    </td>
                                                    <td class="report-nowrap" x-text="item.order_date_formatted || item.order_date || '—'"></td>
                                                    <td x-text="item.shop_name || '—'"></td>
                                                    <td x-text="item.product_code || '—'"></td>
                                                    <td class="report-name" x-text="item.product_name || ('{{ __('consolidated_product_quantity.unknown_product', ['id' => '']) }}' + item.product_id)"></td>
                                                    <td x-text="item.category_name || '—'"></td>
                                                    <td x-text="item.uom_name || '—'"></td>
                                                    <td class="text-right" x-text="Number(item.quantity || 0).toLocaleString()"></td>
                                                    <td class="text-right" x-text="'$' + Number(item.effective_unit_price || 0).toFixed(2)"></td>
                                                    <td class="text-right font-weight-bold" x-text="'$' + Number(item.total_amount || 0).toFixed(2)"></td>
                                                    <td class="text-right font-weight-bold" x-text="(Number(item.total_income_amount || 0) < 0 ? '-$' + Math.abs(Number(item.total_income_amount || 0)).toFixed(2) : '$' + Number(item.total_income_amount || 0).toFixed(2))"></td>
                                                </tr>
                                            </template>
                                            <template x-if="!detailsData.rows.data || detailsData.rows.data.length === 0">
                                                <tr><td colspan="12"><div class="empty-placeholder"><i class="bx bx-detail"></i><p>{{ __('consolidated_product_quantity.no_order_items') }}</p></div></td></tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>

                                <template x-if="detailsData.rows.last_page > 1">
                                    <div class="modal-pagination" style="display: flex; justify-content: space-between; align-items: center; margin-top: 14px; padding-top: 10px; border-top: 1px solid #e2e8f0;">
                                        <span style="font-size: 12px; color: #64748b;" x-text="'{{ __('customer_remaining_report.results', ['from' => '__FROM__', 'to' => '__TO__', 'total' => '__TOTAL__']) }}'.replace('__FROM__', detailsData.rows.from).replace('__TO__', detailsData.rows.to).replace('__TOTAL__', Number(detailsData.rows.total).toLocaleString())"></span>
                                        <div style="display: flex; gap: 6px; align-items: center;">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="detailsData.rows.current_page <= 1" @click="fetchDetails(detailsProductId, detailsData.rows.current_page - 1)" style="padding: 2px 8px;">
                                                <i class="bx bx-chevron-left"></i>
                                            </button>
                                            <span style="font-size: 12px; padding: 2px 6px; font-weight: 600;" x-text="detailsData.rows.current_page + ' / ' + detailsData.rows.last_page"></span>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="detailsData.rows.current_page >= detailsData.rows.last_page" @click="fetchDetails(detailsProductId, detailsData.rows.current_page + 1)" style="padding: 2px 8px;">
                                                <i class="bx bx-chevron-right"></i>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <div class="report-modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" @click="closeDetailsModal()">{{ __('global.button.close') }}</button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Record Supplier Payment Modal -->
        <template x-if="showPaymentModal">
            <div class="report-modal-backdrop" x-ref="paymentModalBackdrop" @click.self="closePaymentModal()">
                <div class="report-modal-card" x-ref="paymentModalCard" style="max-width: 720px;">
                    <div class="report-modal-header">
                        <h3>
                            <i class="bx bx-dollar-circle text-success"></i>
                            <span>{{ __('consolidated_product_quantity.payment.modal_title') }}</span>
                        </h3>
                        <button type="button" class="btn-close-report-modal" @click="closePaymentModal()">&times;</button>
                    </div>

                    <div class="report-modal-body">
                        <div class="modal-period-summary">
                            <div class="modal-summary-box">
                                <span>{{ __('consolidated_product_quantity.product_name') }}</span>
                                <strong x-text="paymentModal.product_name || '—'"></strong>
                            </div>
                            <div class="modal-summary-box">
                                <span>{{ __('consolidated_product_quantity.payment.period') }}</span>
                                <strong x-text="paymentModal.from_date + ' → ' + paymentModal.to_date"></strong>
                            </div>
                            <div class="modal-summary-box">
                                <span>{{ __('consolidated_product_quantity.total_income_amount') }}</span>
                                <strong class="text-primary" x-text="'$' + Number(paymentModal.total_income_amount || 0).toFixed(2)"></strong>
                            </div>
                            <div class="modal-summary-box">
                                <span>{{ __('consolidated_product_quantity.payment.already_paid') }}</span>
                                <strong class="text-success" x-text="'$' + Number(paymentModal.total_paid_amount || 0).toFixed(2)"></strong>
                            </div>
                            <template x-if="paymentModal.overlapping_settlement">
                                <div class="modal-summary-box">
                                    <span>{{ __('consolidated_product_quantity.payment.overlapping_paid') }}</span>
                                    <strong class="text-warning" x-text="'$' + Number(paymentModal.overlapping_settlement.paid_amount || 0).toFixed(2)"></strong>
                                    <small x-text="paymentModal.overlapping_settlement.from_date + ' → ' + paymentModal.overlapping_settlement.to_date + ' · ' + paymentModal.overlapping_settlement.shop_name"></small>
                                </div>
                            </template>
                            <div class="modal-summary-box">
                                <span>{{ __('consolidated_product_quantity.outstanding_balance') }}</span>
                                <strong class="text-danger" x-text="'$' + Number(paymentModal.outstanding_balance || 0).toFixed(2)"></strong>
                            </div>
                        </div>

                        <template x-if="paymentModal.has_search">
                            <div class="cpq-alert-warning" role="alert">
                                <i class="bx bx-info-circle"></i>
                                <span>{{ __('consolidated_product_quantity.payment.search_warning') }}</span>
                            </div>
                        </template>

                        <template x-if="paymentError">
                            <div class="cpq-alert-error" role="alert" x-text="paymentError"></div>
                        </template>

                        <div class="cpq-payment-grid">
                            <div class="cpq-payment-field" style="grid-column: 1 / -1;" x-id="['cpq-pay-supplier']">
                                <label :for="$id('cpq-pay-supplier')">
                                    {{ __('consolidated_product_quantity.payment.supplier') }} <span class="req">*</span>
                                </label>
                                <div class="select2Group">
                                    <select :id="$id('cpq-pay-supplier')" x-ref="paymentSupplierSelect" class="SelectField select2">
                                        <option value="">{{ __('consolidated_product_quantity.payment.select_supplier') }}</option>
                                        @foreach (($suppliers ?? collect()) as $supplier)
                                            <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="select2Reset" x-show="paymentForm.supplier_id" @click.stop="resetPaymentSupplier()" role="button" tabindex="0" aria-label="{{ __('global.button.reset') }}" style="display: none;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                    </div>
                                </div>
                                <small style="display: block; margin-top: 4px; color: #64748b; font-size: 11.5px;">
                                    {{ __('consolidated_product_quantity.payment.supplier_hint') }}
                                </small>
                            </div>

                            <div class="cpq-payment-field" x-id="['cpq-pay-amount']">
                                <label :for="$id('cpq-pay-amount')">
                                    {{ __('consolidated_product_quantity.payment.payment_amount') }} <span class="req">*</span>
                                </label>
                                <input type="number" step="0.01" min="0.01" :max="paymentModal.outstanding_balance"
                                    :id="$id('cpq-pay-amount')" x-model="paymentForm.amount" class="cpq-input" placeholder="0.00">
                            </div>

                            <div class="cpq-payment-field" x-id="['cpq-pay-date']">
                                <label :for="$id('cpq-pay-date')">
                                    {{ __('consolidated_product_quantity.payment.payment_date') }} <span class="req">*</span>
                                </label>
                                <div class="filter-date-input" @click="$refs.paymentDateInput.focus()">
                                    <input type="text" :id="$id('cpq-pay-date')" x-ref="paymentDateInput"
                                        x-model="paymentForm.payment_date" class="cpq-input" autocomplete="off"
                                        placeholder="{{ __('sales_report.filter.placeholder_date') }}">
                                    <i class="bx bx-calendar" aria-hidden="true"></i>
                                </div>
                            </div>

                            <div class="cpq-payment-field" x-id="['cpq-pay-method']">
                                <label :for="$id('cpq-pay-method')">
                                    {{ __('consolidated_product_quantity.payment.payment_method') }} <span class="req">*</span>
                                </label>
                                <div class="select2Group">
                                    <select :id="$id('cpq-pay-method')" x-ref="paymentMethodSelect" class="SelectField select2">
                                        @foreach (['Cash' => 'cash', 'Bank Transfer' => 'bank_transfer', 'ABA Pay' => 'aba', 'Cheque' => 'cheque', 'Credit Note' => 'credit_note', 'Other' => 'other'] as $methodVal => $methodKey)
                                            <option value="{{ $methodVal }}">{{ __('other_income.payment_methods.' . $methodKey) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="cpq-payment-field" x-id="['cpq-pay-ref']">
                                <label :for="$id('cpq-pay-ref')">{{ __('consolidated_product_quantity.payment.reference_no') }}</label>
                                <input type="text" :id="$id('cpq-pay-ref')" x-model="paymentForm.reference_no" class="cpq-input"
                                    maxlength="100" placeholder="{{ __('consolidated_product_quantity.payment.reference_placeholder') }}">
                            </div>

                            <div class="cpq-payment-field" style="grid-column: 1 / -1;" x-id="['cpq-pay-note']">
                                <label :for="$id('cpq-pay-note')">{{ __('consolidated_product_quantity.payment.note') }}</label>
                                <textarea :id="$id('cpq-pay-note')" x-model="paymentForm.note" rows="2" class="cpq-input"
                                    maxlength="1000" placeholder="{{ __('consolidated_product_quantity.payment.note_placeholder') }}"></textarea>
                            </div>

                            <div class="cpq-payment-field" style="grid-column: 1 / -1;" x-id="['cpq-pay-receipt']">
                                <label :for="$id('cpq-pay-receipt')">{{ __('consolidated_product_quantity.payment.receipt') }}</label>
                                <input type="file" :id="$id('cpq-pay-receipt')" x-ref="paymentReceiptInput" class="cpq-input"
                                    style="padding-top: 8px;" accept=".pdf,.jpg,.jpeg,.png,.webp">
                            </div>
                        </div>
                    </div>

                    <div class="report-modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" @click="closePaymentModal()" :disabled="submittingPayment">{{ __('global.button.cancel') }}</button>
                        <button type="button" class="cpq-btn-full" @click="submitPayment()" :disabled="submittingPayment">
                            <i class="bx bx-check-circle"></i>
                            <span x-text="submittingPayment ? @js(__('consolidated_product_quantity.payment.processing')) : @js(__('consolidated_product_quantity.payment.submit_btn'))"></span>
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Payment History Modal -->
        <template x-if="showHistoryModal">
            <div class="report-modal-backdrop" @click.self="closeHistoryModal()">
                <div class="report-modal-card" style="max-width: 1050px;">
                    <div class="report-modal-header">
                        <h3>
                            <i class="bx bx-history text-primary"></i>
                            <span>{{ __('consolidated_product_quantity.payment.history_modal_title') }}</span>
                        </h3>
                        <button type="button" class="btn-close-report-modal" @click="closeHistoryModal()">&times;</button>
                    </div>

                    <div class="report-modal-body">
                        <template x-if="historyLoading">
                            <div style="padding: 40px; text-align: center;">
                                <div class="loading loadingSubmit" style="position: static; transform: none; display: inline-block;">
                                    <span id="spinner"></span>
                                    <label>{{ __('consolidated_product_quantity.payment.processing') }}</label>
                                </div>
                            </div>
                        </template>

                        <template x-if="!historyLoading && historyData">
                            <div>
                                <div class="modal-period-summary">
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.product_name') }}</span>
                                        <strong x-text="historyData.settlement.product_name || '—'"></strong>
                                    </div>
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.payment.period') }}</span>
                                        <strong x-text="historyData.settlement.period_start + ' → ' + historyData.settlement.period_end"></strong>
                                    </div>
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.total_income_amount') }}</span>
                                        <strong class="text-primary" x-text="'$' + Number(historyData.settlement.total_income_amount || 0).toFixed(2)"></strong>
                                    </div>
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.total_paid_amount') }}</span>
                                        <strong class="text-success" x-text="'$' + Number(historyData.settlement.total_paid_amount || 0).toFixed(2)"></strong>
                                    </div>
                                    <div class="modal-summary-box">
                                        <span>{{ __('consolidated_product_quantity.outstanding_balance') }}</span>
                                        <strong class="text-danger" x-text="'$' + Number(historyData.settlement.outstanding_balance || 0).toFixed(2)"></strong>
                                    </div>
                                </div>

                                <template x-if="Number(historyData.settlement.overpaid_amount || 0) > 0">
                                    <div class="cpq-alert-warning" x-text="@js(__('consolidated_product_quantity.payment.overpaid_notice', ['amount' => '__AMT__'])).replace('__AMT__', Number(historyData.settlement.overpaid_amount || 0).toFixed(2))"></div>
                                </template>

                                <div class="table-responsive-custom">
                                    <table class="report-data-table">
                                        <thead>
                                            <tr>
                                                <th scope="col" class="text-center">{{ __('global.table.no') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.payment_number') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.payment_date') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.supplier') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.payment_method') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.reference_no') }}</th>
                                                <th scope="col" class="text-right">{{ __('consolidated_product_quantity.payment.payment_amount') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.other_income_ref') }}</th>
                                                <th scope="col">{{ __('consolidated_product_quantity.payment.recorded_by') }}</th>
                                                <th scope="col" class="text-center">{{ __('consolidated_product_quantity.actions') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(item, index) in historyData.payments" :key="item.id">
                                                <tr>
                                                    <td class="text-center" x-text="index + 1"></td>
                                                    <td class="font-weight-bold" x-text="item.payment_number"></td>
                                                    <td class="report-nowrap" x-text="item.payment_date"></td>
                                                    <td x-text="item.supplier_name || '—'"></td>
                                                    <td x-text="item.payment_method"></td>
                                                    <td>
                                                        <span x-text="item.reference_no || '—'"></span>
                                                        <template x-if="item.note">
                                                            <div style="font-size: 11px; color: #64748b;" x-text="item.note"></div>
                                                        </template>
                                                        <template x-if="item.receipt_url">
                                                            <div>
                                                                <a :href="item.receipt_url" target="_blank" class="report-link" style="font-size: 11px;" x-text="item.receipt_name || 'Receipt'"></a>
                                                            </div>
                                                        </template>
                                                    </td>
                                                    <td class="text-right font-weight-bold text-success" x-text="'$' + Number(item.amount || 0).toFixed(2)"></td>
                                                    <td>
                                                        <template x-if="item.other_income_id">
                                                            <span class="method-tag" x-text="@js(__('consolidated_product_quantity.payment.view_other_income', ['id' => '__ID__'])).replace('__ID__', item.other_income_id)"></span>
                                                        </template>
                                                        <template x-if="!item.other_income_id">
                                                            <span>—</span>
                                                        </template>
                                                    </td>
                                                    <td x-text="item.created_by_name || 'System'"></td>
                                                    <td class="text-center">
                                                        @can('report-consolidated-product-quantity-payment')
                                                            <button type="button" class="btn-drilldown" style="color: #dc2626 !important; border-color: #fecaca !important;"
                                                                :disabled="deletingPaymentId === item.id" @click="voidPayment(item)">
                                                                <i class="bx bx-trash"></i>
                                                                <span>{{ __('consolidated_product_quantity.payment.void_payment') }}</span>
                                                            </button>
                                                        @endcan
                                                    </td>
                                                </tr>
                                            </template>
                                            <template x-if="!historyData.payments || historyData.payments.length === 0">
                                                <tr><td colspan="10"><div class="empty-placeholder"><i class="bx bx-history"></i><p>{{ __('consolidated_product_quantity.payment.no_payments') }}</p></div></td></tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="report-modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" @click="closeHistoryModal()">{{ __('global.button.close') }}</button>
                    </div>
                </div>
            </div>
        </template>
    </div>
@stop
@section('script')
    @include('admin::pages.report.partials.excel-assets')
    @include('admin::pages.report.consolidatedProductQuantity.script')
@stop
