@extends('admin::shared.layout')
@section('layout')
    @php
        $instanceId = 'income-expense-report-' . (string) \Illuminate\Support\Str::uuid();
        $formId = $instanceId . '-filter-form';
        $currentParams = array_merge(request()->query(), ['grouping' => $grouping]);
    @endphp
    <style>
        .income-expense-report-wrapper { width: 100%; padding: 0; }
        .income-expense-report-wrapper .report-filter-panel,
        .income-expense-report-wrapper .report-table-card {
            background: #fff; border: 1px solid #edf2f7; border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .03); margin-bottom: 14px;
        }
        .income-expense-report-wrapper .report-filter-panel { padding: 14px 18px; }
        .income-expense-report-wrapper .filter-header-row {
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;
        }
        .income-expense-report-wrapper .preset-badge-group { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
        .income-expense-report-wrapper .preset-label { margin-right: 4px; color: #64748b; font-size: 12px; font-weight: 600; }
        .income-expense-report-wrapper .preset-btn {
            display: inline-flex; align-items: center; gap: 4px; padding: 5px 12px;
            border: 1px solid #e2e8f0; border-radius: 6px; background: #f8fafc; color: #475569;
            font-size: 12px; font-weight: 500; text-decoration: none; transition: all .15s ease;
        }
        .income-expense-report-wrapper .preset-btn:hover { background: #e2e8f0; color: #1e293b; }
        .income-expense-report-wrapper .preset-btn.active { border-color: #2563eb; background: #2563eb; color: #fff; }
        .income-expense-report-wrapper .filter-form-grid {
            display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;
        }
        .income-expense-report-wrapper .filter-form-grid > .filter-field-wrap {
            flex: 1 1 160px; min-width: 0;
        }
        .income-expense-report-wrapper .filter-field-wrap label {
            display: block; margin: 0 0 5px; color: #64748b; font-size: 11px; font-weight: 600;
            letter-spacing: .3px; text-transform: uppercase;
        }
        .income-expense-report-wrapper .filter-input {
            box-sizing: border-box; width: 100%; height: 43px; padding: 0 10px;
            border: 1px solid #cbd5e1; border-radius: 7px; background: #fff;
            color: #0f172a; font-size: 12.5px; font-weight: 500; outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .income-expense-report-wrapper .filter-input:focus {
            border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37, 99, 235, .12);
        }
        .income-expense-report-wrapper .filter-date-input { position: relative; cursor: pointer; }
        .income-expense-report-wrapper .filter-date-input .filter-input { padding-right: 36px; cursor: pointer; }
        .income-expense-report-wrapper .filter-date-input i {
            position: absolute; top: 50%; right: 12px; transform: translateY(-50%);
            color: #64748b; font-size: 18px; pointer-events: none;
        }
        .income-expense-report-wrapper .filter-actions-wrap {
            display: flex; flex: 0 1 auto; flex-wrap: wrap; align-items: center; gap: 8px;
            min-height: 43px; max-width: 100%;
        }
        .income-expense-report-wrapper .filter-actions-wrap > .btn-filter-search,
        .income-expense-report-wrapper .filter-actions-wrap > .btn-filter-reset { flex-shrink: 0; white-space: nowrap; }
        .income-expense-report-wrapper .btn-filter-search {
            height: 43px; padding: 0 16px; border: none; border-radius: 7px; background: #2563eb;
            color: #fff; font-size: 12.5px; font-weight: 600; display: inline-flex; align-items: center;
            gap: 6px; cursor: pointer; transition: background .15s ease;
        }
        .income-expense-report-wrapper .btn-filter-search:hover { background: #1d4ed8; }
        .income-expense-report-wrapper .btn-filter-reset {
            height: 43px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 7px; background: #f1f5f9;
            color: #475569; font-size: 12.5px; font-weight: 500; display: inline-flex; align-items: center;
            gap: 4px; text-decoration: none; transition: background .15s ease; white-space: nowrap;
        }
        .income-expense-report-wrapper .btn-filter-reset:hover { background: #e2e8f0; color: #1e293b; }
        .income-expense-report-wrapper .kpi-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin: 0 0 14px;
        }
        .income-expense-report-wrapper .kpi-card {
            min-width: 0; display: flex; align-items: center; gap: 14px; padding: 12px 16px;
            border: 1px solid #edf2f7; border-radius: 12px; background: #fff; box-shadow: 0 2px 10px rgba(0, 0, 0, .04);
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .income-expense-report-wrapper .kpi-card:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0, 0, 0, .08); }
        .income-expense-report-wrapper .kpi-icon-wrap {
            width: 48px; height: 48px; flex: 0 0 48px; display: flex; align-items: center; justify-content: center;
            border-radius: 10px; font-size: 24px;
        }
        .income-expense-report-wrapper .kpi-icon-wrap.primary { background: rgba(59, 130, 246, .12); color: #2563eb; }
        .income-expense-report-wrapper .kpi-icon-wrap.success { background: rgba(16, 185, 129, .12); color: #059669; }
        .income-expense-report-wrapper .kpi-icon-wrap.warning { background: rgba(245, 158, 11, .12); color: #d97706; }
        .income-expense-report-wrapper .kpi-icon-wrap.danger { background: rgba(239, 68, 68, .12); color: #dc2626; }
        .income-expense-report-wrapper .kpi-icon-wrap.purple { background: rgba(139, 92, 246, .12); color: #7c3aed; }
        .income-expense-report-wrapper .kpi-info { flex: 1; min-width: 0; }
        .income-expense-report-wrapper .kpi-title { margin-bottom: 4px; color: #64748b; font-size: 11px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; }
        .income-expense-report-wrapper .kpi-value { color: #1e293b; font-size: 20px; font-weight: 700; line-height: 1.2; }
        .income-expense-report-wrapper .kpi-sub { margin-top: 4px; overflow: hidden; color: #94a3b8; font-size: 11px; text-overflow: ellipsis; white-space: nowrap; }
        .income-expense-report-wrapper .report-table-card { margin-bottom: 16px; overflow: hidden; }
        .income-expense-report-wrapper .table-header-bar {
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;
            padding: 12px 18px; border-bottom: 1px solid #edf2f7;
        }
        .income-expense-report-wrapper .table-title { display: flex; align-items: center; gap: 8px; color: #1e293b; font-size: 15px; font-weight: 700; }
        .income-expense-report-wrapper .table-count-badge { padding: 2px 8px; border-radius: 20px; background: #eff6ff; color: #2563eb; font-size: 12px; font-weight: 600; }
        .income-expense-report-wrapper .view-grouping-toggle { display: inline-flex; align-items: center; gap: 8px; }
        .income-expense-report-wrapper .toggle-label { color: #64748b; font-size: 12px; font-weight: 600; }
        .income-expense-report-wrapper .toggle-pill-group { display: inline-flex; gap: 2px; padding: 3px; border-radius: 8px; background: #e2e8f0; }
        .income-expense-report-wrapper .toggle-pill { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 6px; color: #475569; font-size: 12px; font-weight: 600; text-decoration: none; transition: all .2s ease; }
        .income-expense-report-wrapper .toggle-pill:hover { background: rgba(255, 255, 255, .65); color: #1e293b; }
        .income-expense-report-wrapper .toggle-pill.active { background: #fff; color: #2563eb; box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
        .income-expense-report-wrapper .table-scroll { overflow-x: auto; }
        .income-expense-report-wrapper .income-expense-table { width: 100%; min-width: 880px; border-collapse: collapse; font-size: 13px; }
        .income-expense-report-wrapper .income-expense-table th {
            padding: 12px 16px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;
            color: #475569; font-size: 12px; font-weight: 600; letter-spacing: .4px; text-align: left;
            text-transform: uppercase; white-space: nowrap;
        }
        .income-expense-report-wrapper .income-expense-table td { padding: 13px 16px; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .income-expense-report-wrapper .income-expense-table tbody tr:hover td { background: #f8fafc; }
        .income-expense-report-wrapper .btn-view-details {
            display: inline-flex !important; align-items: center !important; gap: 4px; padding: 5px 10px !important;
            border: 1px solid #bfdbfe !important; border-radius: 6px !important; background: #eff6ff;
            color: #2563eb !important; font-size: 12px; font-weight: 600; cursor: pointer !important;
            transition: all .15s ease; min-width: 0 !important;height: 30px;
        }
        .income-expense-report-wrapper .btn-view-details:hover { border-color: #2563eb !important; background: #2563eb; color: #fff !important; }
        .income-expense-report-wrapper .source-badge { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 20px; background: #dbeafe; color: #1e40af; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .income-expense-report-wrapper .source-badge.staff_expense { background: #fef3c7; color: #92400e; }
        .income-expense-report-wrapper .source-badge.stock_purchase { background: #fee2e2; color: #b91c1c; }
        .income-expense-report-wrapper .source-badge.other_income { background: #dcfce7; color: #166534; }
        .income-expense-report-wrapper .money-positive { color: #059669 !important; font-weight: 600; }
        .income-expense-report-wrapper .money-negative { color: #dc2626 !important; font-weight: 600; }
        .income-expense-report-wrapper .empty-state { padding: 40px 20px; color: #94a3b8; text-align: center; }
        .income-expense-report-wrapper .btn-excel-export { height: 38px; padding: 0 14px; border: 0; border-radius: 8px; background: #059669; color: #fff; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; transition: background .15s ease; }
        .income-expense-report-wrapper .btn-excel-export svg { fill: currentColor; }
        .income-expense-report-wrapper .modal-overlay {
            position: fixed; inset: 0; z-index: 10550; display: flex; align-items: center; justify-content: center;
            padding: 20px; background: rgba(15, 23, 42, .6); backdrop-filter: blur(3px);
        }
        .income-expense-report-wrapper .modal-box {
            width: 100%; max-width: 1050px; max-height: 90vh; display: flex; flex-direction: column;
            overflow: hidden; border-radius: 14px; background: #fff;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, .1), 0 10px 10px -5px rgba(0, 0, 0, .04);
            animation: incomeExpenseModalFadeIn .2s ease-out;
        }
        @keyframes incomeExpenseModalFadeIn { from { opacity: 0; transform: scale(.98); } to { opacity: 1; transform: scale(1); } }
        .income-expense-report-wrapper .modal-header {
            display: flex; align-items: center; justify-content: space-between; padding: 16px 22px;
            border-bottom: 1px solid #edf2f7; background: #f8fafc;
        }
        .income-expense-report-wrapper .modal-title { display: flex; align-items: center; gap: 8px; color: #0f172a; font-size: 16px; font-weight: 700; }
        .income-expense-report-wrapper .modal-title i { color: #2563eb; }
        .income-expense-report-wrapper .modal-close-btn {
            padding: 4px !important; border: 0 !important; border-radius: 6px !important; background: transparent !important; color: #94a3b8 !important;
            font-size: 22px !important; line-height: 1 !important; cursor: pointer !important; transition: color .15s ease, background .15s ease;min-width: 0 !important; height: 30px !important;
        }
        .income-expense-report-wrapper .modal-close-btn:hover { background: #e2e8f0; color: #0f172a; }
        .income-expense-report-wrapper .modal-body { flex: 1; overflow-y: auto; padding: 20px; }
        .income-expense-report-wrapper .modal-period-summary {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px;
            margin-bottom: 18px; padding: 12px 16px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc;
        }
        .income-expense-report-wrapper .modal-summary-box span { display: block; color: #64748b; font-size: 11px; font-weight: 600; text-transform: uppercase; }
        .income-expense-report-wrapper .modal-summary-box strong { display: block; margin-top: 2px; color: #1e293b; font-size: 16px; }
        .income-expense-report-wrapper .modal-table-wrap { max-height: 440px; overflow: auto; border: 1px solid #edf2f7; border-radius: 8px; }
        .income-expense-report-wrapper .modal-footer { display: flex; justify-content: flex-end; padding: 12px 20px; border-top: 1px solid #e2e8f0; background: #f8fafc; }
        .income-expense-report-wrapper .empty-placeholder { padding: 40px 20px; color: #94a3b8; text-align: center; }
        #ui-datepicker-div.income-expense-report-datepicker { z-index: 9999 !important; }
        @media (max-width: 700px) {
            .income-expense-report-wrapper .kpi-grid { grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
        }
    </style>

    @include('admin::shared.header', ['header_name' => __('income_expense_report.title')])
    <div class="content-wrapper income-expense-report-wrapper" id="{{ $instanceId }}" x-data="xIncomeExpenseReport">
        <div class="header box-shadow-bottom">
            <div class="header-tab">
                <div class="header-tab-wrapper">
                    <div class="menu-row"><div class="tabs">
                        <a href="{{ route('admin-report-income-expense-daily', $currentParams) }}" class="{{ $viewMode === 'daily' ? 'tabActive' : '' }}">
                            <i class="bx bx-calendar-event"></i> {{ __('income_expense_report.tab.daily') }}
                        </a>
                        <a href="{{ route('admin-report-income-expense-monthly', $currentParams) }}" class="{{ $viewMode === 'monthly' ? 'tabActive' : '' }}">
                            <i class="bx bx-calendar-alt"></i> {{ __('income_expense_report.tab.monthly') }}
                        </a>
                    </div></div>
                </div>
                <div class="header-action-button">
                    @can('report-income-expense-excel')
                        <button type="button" @click="excel()" class="btn-excel-export" :disabled="exportLoading">
                            <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M252.31-180Q222-180 201-201q-21-21-21-51.31v-78.46q0-12.77 8.62-21.38 8.61-8.62 21.38-8.62t21.38 8.62q8.62 8.61 8.62 21.38v78.46q0 4.62 3.85 8.46 3.84 3.85 8.46 3.85h455.38q4.62 0 8.46-3.85 3.85-3.84 3.85-8.46v-78.46q0-12.77 8.62-21.38 8.61-8.62 21.38-8.62t21.38 8.62q8.62 8.61 8.62 21.38v78.46Q780-222 759-201q-21 21-51.31 21H252.31ZM450-664.46l-76.92 76.92q-8.93 8.92-21.19 8.81-12.27-.12-21.58-9.43-8.69-9.3-9-21.07-.31-11.77 9-21.08l124.38-124.38q5.62-5.62 11.85-7.92 6.23-2.31 13.46-2.31t13.46 2.31q6.23 2.3 11.85 7.92l124.38 124.38q8.92 8.92 8.81 20.89-.12 11.96-8.81 21.26-9.31 9.31-21.38 9.62-12.08.31-21.39-9L510-664.46v306q0 12.77-8.62 21.38-8.61 8.62-21.38 8.62t-21.38-8.62q-8.62-8.61-8.62-21.38v-306Z"/></svg>
                            <span x-text="exportLoading ? '{{ __('income_expense_report.button.exporting') }}' : '{{ __('global.button.export') }}">{{ __('global.button.export') }}</span>
                        </button>
                    @endcan
                    <button type="button" s-click-link="{!! url()->current() !!}"><i class="bx bx-refresh"></i><span>{{ __('income_expense_report.button.reload') }}</span></button>
                </div>
            </div>
        </div>

        <div class="content-body" style="padding: 16px 20px 24px;">
            <div class="alert alert-info mb-3"><i class="bx bx-info-circle mr-2" aria-hidden="true"></i>{{ __('income_expense_report.cash_basis_note') }}</div>

            <div class="report-filter-panel">
                <form id="{{ $formId }}" x-ref="filterForm" data-income-expense-filter-form method="GET"
                    action="{{ route($viewMode === 'daily' ? 'admin-report-income-expense-daily' : 'admin-report-income-expense-monthly') }}">
                    <input type="hidden" name="grouping" value="{{ $grouping }}">
                    @if ($viewMode === 'daily')
                        <div class="filter-header-row">
                            <div class="preset-badge-group">
                                <span class="preset-label">{{ __('income_expense_report.presets.title') }}</span>
                                @foreach (['today', 'yesterday', '7days', '30days', 'this_month', 'last_month'] as $preset)
                                    <a href="{{ route('admin-report-income-expense-daily', array_merge(request()->except(['from_date', 'to_date', 'preset', 'page']), ['preset' => $preset, 'grouping' => $grouping])) }}"
                                        class="preset-btn {{ request('preset') === $preset || ($preset === 'today' && !request()->filled('preset') && !request()->filled('from_date') && !request()->filled('to_date')) ? 'active' : '' }}">
                                        {{ __('income_expense_report.presets.' . ($preset === '7days' ? 'last_7_days' : ($preset === '30days' ? 'last_30_days' : $preset))) }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="filter-form-grid">
                        @if ($viewMode === 'daily')
                            <div class="filter-field-wrap">
                                <label for="{{ $instanceId }}-from-date">{{ __('income_expense_report.filter.from_date') }}</label>
                                <div class="filter-date-input" @click="$refs.fromDate.focus()">
                                    <input type="text" name="from_date" id="{{ $instanceId }}-from-date" x-ref="fromDate" class="filter-input"
                                        value="{{ $from_date }}" autocomplete="off" placeholder="{{ __('income_expense_report.filter.placeholder_date') }}">
                                    <i class="bx bx-calendar" aria-hidden="true"></i>
                                </div>
                            </div>
                            <div class="filter-field-wrap">
                                <label for="{{ $instanceId }}-to-date">{{ __('income_expense_report.filter.to_date') }}</label>
                                <div class="filter-date-input" @click="$refs.toDate.focus()">
                                    <input type="text" name="to_date" id="{{ $instanceId }}-to-date" x-ref="toDate" class="filter-input"
                                        value="{{ $to_date }}" autocomplete="off" placeholder="{{ __('income_expense_report.filter.placeholder_date') }}">
                                    <i class="bx bx-calendar" aria-hidden="true"></i>
                                </div>
                            </div>
                        @else
                            <div class="filter-field-wrap">
                                <label for="{{ $instanceId }}-year">{{ __('income_expense_report.filter.year') }}</label>
                                <div class="select2Group">
                                    <select name="year" id="{{ $instanceId }}-year" class="SelectField select2">
                                        @foreach ($availableYears as $yearOption)
                                            <option value="{{ $yearOption }}" {{ (int) $selectedYear === (int) $yearOption ? 'selected' : '' }}>{{ $yearOption }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="filter-field-wrap">
                                <label for="{{ $instanceId }}-from-month">{{ __('income_expense_report.filter.from_month') }}</label>
                                <div class="select2Group">
                                    <select name="from_month" id="{{ $instanceId }}-from-month" class="SelectField select2">
                                        @for ($month = 1; $month <= 12; $month++)
                                            <option value="{{ $month }}" {{ (int) $from_month === $month ? 'selected' : '' }}>{{ __('income_expense_report.months.' . $month) }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>
                            <div class="filter-field-wrap">
                                <label for="{{ $instanceId }}-to-month">{{ __('income_expense_report.filter.to_month') }}</label>
                                <div class="select2Group">
                                    <select name="to_month" id="{{ $instanceId }}-to-month" class="SelectField select2">
                                        @for ($month = 1; $month <= 12; $month++)
                                            <option value="{{ $month }}" {{ (int) $to_month === $month ? 'selected' : '' }}>{{ __('income_expense_report.months.' . $month) }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>
                        @endif

                        <div class="filter-field-wrap">
                            <label for="{{ $instanceId }}-shop">{{ __('income_expense_report.filter.shop') }}</label>
                            <div class="select2Group">
                                <select name="shop_id" id="{{ $instanceId }}-shop" class="SelectField select2">
                                    <option value="">{{ __('income_expense_report.filter.all_shops') }}</option>
                                    @foreach ($shops as $shop)
                                        <option value="{{ $shop->id }}" {{ (string) $filters['shop_id'] === (string) $shop->id ? 'selected' : '' }}>{{ $shop->name }}</option>
                                    @endforeach
                                </select>
                                <div class="select2Reset" x-show="filterValues.shop_id" @click.stop="resetFilter('shop_id')" title="{{ __('income_expense_report.button.reset') }}" style="display: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                </div>
                            </div>
                        </div>

                        <div class="filter-field-wrap">
                            <label for="{{ $instanceId }}-source">{{ __('income_expense_report.filter.source') }}</label>
                            <div class="select2Group">
                                <select name="source" id="{{ $instanceId }}-source" class="SelectField select2">
                                    <option value="all" {{ $filters['source'] === 'all' ? 'selected' : '' }}>{{ __('income_expense_report.filter.all_sources') }}</option>
                                    @foreach ($sources as $sourceOption)
                                        <option value="{{ $sourceOption }}" {{ $filters['source'] === $sourceOption ? 'selected' : '' }}>{{ __('income_expense_report.source.' . $sourceOption) }}</option>
                                    @endforeach
                                </select>
                                <div class="select2Reset" x-show="filterValues.source && filterValues.source !== 'all'" @click.stop="resetFilter('source', 'all')" title="{{ __('income_expense_report.button.reset') }}" style="display: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                </div>
                            </div>
                        </div>

                        <div class="filter-field-wrap">
                            <label for="{{ $instanceId }}-payment-method">{{ __('income_expense_report.filter.payment_method') }}</label>
                            <div class="select2Group">
                                <select name="payment_method" id="{{ $instanceId }}-payment-method" class="SelectField select2">
                                    <option value="all" {{ $filters['payment_method'] === 'all' ? 'selected' : '' }}>{{ __('income_expense_report.filter.all_payment_methods') }}</option>
                                    @foreach ($paymentMethods as $method)
                                        <option value="{{ $method }}" {{ mb_strtolower($filters['payment_method']) === mb_strtolower($method) ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $method)) }}</option>
                                    @endforeach
                                </select>
                                <div class="select2Reset" x-show="filterValues.payment_method && filterValues.payment_method !== 'all'" @click.stop="resetFilter('payment_method', 'all')" title="{{ __('income_expense_report.button.reset') }}" style="display: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                </div>
                            </div>
                        </div>

                        <div class="filter-field-wrap">
                            <label for="{{ $instanceId }}-expense-type">{{ __('income_expense_report.filter.expense_type') }}</label>
                            <div class="select2Group">
                                <select name="expense_type" id="{{ $instanceId }}-expense-type" class="SelectField select2">
                                    <option value="all" {{ $filters['expense_type'] === 'all' ? 'selected' : '' }}>{{ __('income_expense_report.filter.all_expense_types') }}</option>
                                    @foreach ($expenseTypes as $type)
                                        <option value="{{ $type->value }}" {{ $filters['expense_type'] === $type->value ? 'selected' : '' }}>{{ $type->label() }}</option>
                                    @endforeach
                                </select>
                                <div class="select2Reset" x-show="filterValues.expense_type && filterValues.expense_type !== 'all'" @click.stop="resetFilter('expense_type', 'all')" title="{{ __('income_expense_report.button.reset') }}" style="display: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                </div>
                            </div>
                        </div>

                        <div class="filter-field-wrap">
                            <label for="{{ $instanceId }}-search">{{ __('income_expense_report.filter.search') }}</label>
                            <input type="text" name="search" id="{{ $instanceId }}-search" class="filter-input" value="{{ $filters['search'] }}" placeholder="{{ __('income_expense_report.filter.search_placeholder') }}">
                        </div>
                        <div class="filter-actions-wrap">
                            <button type="submit" class="btn-filter-search"><i class="bx bx-search"></i><span>{{ __('income_expense_report.button.filter') }}</span></button>
                            <a href="{{ route($viewMode === 'daily' ? 'admin-report-income-expense-daily' : 'admin-report-income-expense-monthly', ['grouping' => $grouping]) }}" class="btn-filter-reset" title="{{ __('income_expense_report.button.reset_tooltip') }}"><i class="bx bx-reset"></i><span>{{ __('income_expense_report.button.reset') }}</span></a>
                        </div>
                    </div>
                </form>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card"><div class="kpi-icon-wrap success"><i class="bx bx-trending-up"></i></div><div class="kpi-info"><div class="kpi-title">{{ __('income_expense_report.kpi.total_income') }}</div><div class="kpi-value">${{ number_format($summary['total_income'], 2) }}</div><div class="kpi-sub">{{ number_format($summary['transactions_count']) }} {{ __('income_expense_report.kpi.transactions') }}</div></div></div>
                <div class="kpi-card"><div class="kpi-icon-wrap warning"><i class="bx bx-user-minus"></i></div><div class="kpi-info"><div class="kpi-title">{{ __('income_expense_report.kpi.staff_expenses') }}</div><div class="kpi-value">${{ number_format($summary['staff_expenses'], 2) }}</div><div class="kpi-sub">{{ __('income_expense_report.kpi.staff_deduction_note') }}</div></div></div>
                <div class="kpi-card"><div class="kpi-icon-wrap danger"><i class="bx bx-package"></i></div><div class="kpi-info"><div class="kpi-title">{{ __('income_expense_report.kpi.stock_purchases') }}</div><div class="kpi-value">${{ number_format($summary['stock_purchase_expenses'], 2) }}</div><div class="kpi-sub">{{ __('income_expense_report.source.stock_purchase') }}</div></div></div>
                <div class="kpi-card"><div class="kpi-icon-wrap warning"><i class="bx bx-wallet"></i></div><div class="kpi-info"><div class="kpi-title">{{ __('income_expense_report.kpi.total_outflow') }}</div><div class="kpi-value">${{ number_format($summary['total_expenses'], 2) }}</div><div class="kpi-sub">{{ __('income_expense_report.kpi.transactions') }}: {{ number_format($summary['source_counts']['staff_expense'] + $summary['source_counts']['stock_purchase']) }}</div></div></div>
                <div class="kpi-card"><div class="kpi-icon-wrap primary"><i class="bx bx-transfer"></i></div><div class="kpi-info"><div class="kpi-title">{{ __('income_expense_report.kpi.net_cash_movement') }}</div><div class="kpi-value {{ $summary['net_cash_movement'] < 0 ? 'money-negative' : 'money-positive' }}">${{ number_format($summary['net_cash_movement'], 2) }}</div><div class="kpi-sub">{{ __('income_expense_report.kpi.total_income') }} − {{ __('income_expense_report.kpi.total_outflow') }}</div></div></div>
            </div>

            <div class="report-table-card">
                <div class="table-header-bar">
                    <div class="table-title">
                        <i class="bx {{ $grouping === 'grouped' ? ($viewMode === 'daily' ? 'bx-calendar-event' : 'bx-calendar-alt') : 'bx-list-ul' }}"></i>
                        @if ($grouping === 'grouped')
                            <span>{{ $viewMode === 'daily' ? __('income_expense_report.table.daily_breakdown') : __('income_expense_report.table.monthly_breakdown') }}</span>
                            <span class="table-count-badge">{{ count($rows ?? []) }} {{ $viewMode === 'daily' ? __('income_expense_report.table.days_recorded') : __('income_expense_report.table.months_recorded') }}</span>
                        @else
                            <span>{{ __('income_expense_report.table.itemized_transactions') }}</span>
                            <span class="table-count-badge">{{ $ungroupedRows?->total() ?? 0 }} {{ __('income_expense_report.table.transactions_recorded') }}</span>
                        @endif
                    </div>
                    <div class="view-grouping-toggle">
                        <span class="toggle-label">{{ __('income_expense_report.button.view_as') }}:</span>
                        <div class="toggle-pill-group">
                            <a href="{{ route($viewMode === 'daily' ? 'admin-report-income-expense-daily' : 'admin-report-income-expense-monthly', array_merge(request()->query(), ['grouping' => 'ungrouped', 'page' => 1])) }}" class="toggle-pill {{ $grouping === 'ungrouped' ? 'active' : '' }}"><i class="bx bx-list-ul"></i>{{ __('income_expense_report.button.ungrouped') }}</a>
                            <a href="{{ route($viewMode === 'daily' ? 'admin-report-income-expense-daily' : 'admin-report-income-expense-monthly', array_merge(request()->query(), ['grouping' => 'grouped', 'page' => 1])) }}" class="toggle-pill {{ $grouping === 'grouped' ? 'active' : '' }}"><i class="bx bx-calendar"></i>{{ __('income_expense_report.button.grouped') }}</a>
                        </div>
                    </div>
                </div>
                <div class="table-scroll">
                    @if ($grouping === 'grouped')
                        <table class="income-expense-table">
                            <thead><tr>
                                <th>{{ __('income_expense_report.table.period') }}</th><th>{{ __('income_expense_report.table.transactions') }}</th>
                                <th style="text-align:right">{{ __('income_expense_report.table.sales_income') }} ($)</th><th style="text-align:right">{{ __('income_expense_report.table.other_income') }} ($)</th>
                                <th style="text-align:right">{{ __('income_expense_report.table.total_income') }} ($)</th><th style="text-align:right">{{ __('income_expense_report.table.staff_expenses') }} ($)</th>
                                <th style="text-align:right">{{ __('income_expense_report.table.stock_purchases') }} ($)</th><th style="text-align:right">{{ __('income_expense_report.table.total_expenses') }} ($)</th>
                                <th style="text-align:right">{{ __('income_expense_report.table.net_movement') }} ($)</th><th style="text-align:center">{{ __('income_expense_report.table.actions') }}</th>
                            </tr></thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr>
                                <td style="white-space: nowrap;"><strong style="color:#0f172a;white-space: nowrap;">{{ $row['period_label'] }}</strong>@if ($viewMode === 'daily')<small style="display:block;color:#64748b">{{ $row['day_name'] }}</small>@endif</td>
                                        <td>{{ number_format($row['transactions_count']) }}</td>
                                        <td style="text-align:right">${{ number_format($row['sales_income'], 2) }}</td><td style="text-align:right">${{ number_format($row['other_income'], 2) }}</td>
                                        <td style="text-align:right" class="money-positive">${{ number_format($row['total_income'], 2) }}</td><td style="text-align:right">${{ number_format($row['staff_expenses'], 2) }}</td>
                                        <td style="text-align:right">${{ number_format($row['stock_purchase_expenses'], 2) }}</td><td style="text-align:right">${{ number_format($row['total_expenses'], 2) }}</td>
                                        <td style="text-align:right" class="{{ $row['net_cash_movement'] < 0 ? 'money-negative' : 'money-positive' }}">${{ number_format($row['net_cash_movement'], 2) }}</td>
                                        <td style="text-align:center; white-space:nowrap;">
                                            <button type="button" class="btn-view-details" @click="openPeriodDetails('{{ $row['period_key'] }}')">
                                                <i class="bx bx-show"></i><span>{{ __('income_expense_report.button.details') }}</span>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="empty-state">{{ __('income_expense_report.table.empty') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    @else
                        <table class="income-expense-table">
                            <thead><tr>
                                <th>{{ __('income_expense_report.table.no') }}</th><th>{{ __('income_expense_report.table.date') }}</th>
                                <th>{{ __('income_expense_report.table.source') }}</th>
                                <th>{{ __('income_expense_report.table.description') }}</th><th>{{ __('income_expense_report.table.shop') }}</th>
                                <th>{{ __('income_expense_report.table.payment_method') }}</th><th style="text-align:right">{{ __('income_expense_report.table.income') }} ($)</th>
                                <th style="text-align:right">{{ __('income_expense_report.table.expense') }} ($)</th><th style="text-align:right">{{ __('income_expense_report.table.net_movement') }} ($)</th>
                            </tr></thead>
                            <tbody>
                                @forelse ($ungroupedRows as $row)
                                    <tr>
                                        <td>{{ $row['index'] }}</td><td style="white-space:nowrap">{{ $row['transaction_date_formatted'] }}</td>
                                        <td><span class="source-badge {{ $row['source_key'] }}">{{ $row['source_label'] }}</span>@if ($row['expense_type'])<small style="display:block;color:#94a3b8;margin-top:3px">{{ $row['expense_type_label'] }}</small>@endif</td>
                                        <td>{{ $row['description'] }}</td><td>{{ $row['shop_name'] }}</td>
                                        <td>{{ $row['payment_method'] }}</td>
                                        <td style="text-align:right" class="{{ $row['income_amount'] < 0 ? 'money-negative' : ($row['income_amount'] > 0 ? 'money-positive' : '') }}">{{ $row['income_amount'] == 0 ? '—' : '$' . number_format($row['income_amount'], 2) }}</td>
                                        <td style="text-align:right" class="{{ $row['expense_amount'] < 0 ? 'money-positive' : ($row['expense_amount'] > 0 ? 'money-negative' : '') }}">{{ $row['expense_amount'] == 0 ? '—' : '$' . number_format($row['expense_amount'], 2) }}</td>
                                        <td style="text-align:right" class="{{ $row['net_amount'] < 0 ? 'money-negative' : ($row['net_amount'] > 0 ? 'money-positive' : '') }}">{{ $row['net_amount'] == 0 ? '—' : '$' . number_format($row['net_amount'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="empty-state">{{ __('income_expense_report.table.empty') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    @endif
                </div>
                @if ($grouping === 'ungrouped')
                    <div class="paginationLayout2" style="padding: 12px 18px; border-top: 1px solid #e2e8f0; background: #fafbfc;">
                        @include('admin::components.pagination', ['paginate' => $ungroupedRows])
                    </div>
                @endif
            </div>
        </div>

        <template x-if="showDetailModal">
            <div class="modal-overlay" @click.self="closeDetails()" @keydown.escape.window="closeDetails()">
                <section class="modal-box" role="dialog" aria-modal="true" aria-labelledby="income-expense-modal-title">
                    <div class="modal-header">
                        <div class="modal-title" id="income-expense-modal-title">
                            <i class="bx bx-list-check"></i><span x-text="modalTitle"></span>
                        </div>
                        <button type="button" class="modal-close-btn" aria-label="{{ __('income_expense_report.button.close') }}" @click="closeDetails()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <template x-if="modalLoading"><div class="empty-placeholder"><i class="bx bx-loader-alt bx-spin" style="font-size:40px;color:#2563eb"></i><p>{{ __('income_expense_report.modal.loading') }}</p></div></template>
                        <template x-if="!modalLoading && detailRows.length">
                            <div>
                                <div class="modal-period-summary">
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.kpi.total_income') }}</span><strong style="color:#059669" x-text="'$' + Number(detailSummary.total_income || 0).toFixed(2)"></strong></div>
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.kpi.sales_income') }}</span><strong style="color:#059669" x-text="'$' + Number(detailSummary.sales_income || 0).toFixed(2)"></strong></div>
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.kpi.other_income') }}</span><strong style="color:#059669" x-text="'$' + Number(detailSummary.other_income || 0).toFixed(2)"></strong></div>
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.kpi.staff_expenses') }}</span><strong style="color:#dc2626" x-text="'$' + Number(detailSummary.staff_expenses || 0).toFixed(2)"></strong></div>
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.kpi.stock_purchases') }}</span><strong style="color:#dc2626" x-text="'$' + Number(detailSummary.stock_purchase_expenses || 0).toFixed(2)"></strong></div>
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.kpi.net_cash_movement') }}</span><strong style="color:#2563eb" x-text="'$' + Number(detailSummary.net_cash_movement || 0).toFixed(2)"></strong></div>
                                    <div class="modal-summary-box"><span>{{ __('income_expense_report.table.transactions') }}</span><strong x-text="detailSummary.transactions_count || 0"></strong></div>
                                </div>
                                <div class="modal-table-wrap">
                                <table class="income-expense-table">
                                    <thead><tr><th>{{ __('income_expense_report.table.date') }}</th><th>{{ __('income_expense_report.table.source') }}</th><th>{{ __('income_expense_report.table.description') }}</th><th>{{ __('income_expense_report.table.shop') }}</th><th>{{ __('income_expense_report.table.payment_method') }}</th><th>{{ __('income_expense_report.table.income') }}</th><th>{{ __('income_expense_report.table.expense') }}</th><th>{{ __('income_expense_report.table.net_movement') }}</th></tr></thead>
                                    <tbody><template x-for="item in detailRows" :key="item.row_key"><tr>
                                        <td x-text="item.transaction_date_formatted"></td><td><span class="source-badge" :class="item.source_key" x-text="item.source_label"></span></td>
                                        <td x-text="item.description"></td><td x-text="item.shop_name"></td><td x-text="item.payment_method"></td>
                                        <td x-text="Number(item.income_amount) ? '$' + Number(item.income_amount).toFixed(2) : '—'"></td>
                                        <td x-text="Number(item.expense_amount) ? '$' + Number(item.expense_amount).toFixed(2) : '—'"></td>
                                        <td x-text="Number(item.net_amount) ? '$' + Number(item.net_amount).toFixed(2) : '—'"></td>
                                    </tr></template></tbody>
                                </table>
                                </div>
                            </div>
                        </template>
                        <template x-if="!modalLoading && !detailRows.length"><div class="empty-placeholder"><i class="bx bx-receipt" style="font-size:40px;color:#cbd5e1"></i><p>{{ __('income_expense_report.modal.no_rows') }}</p></div></template>
                    </div>
                    {{-- <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" @click="closeDetails()">{{ __('income_expense_report.button.close') }}</button></div> --}}
                </section>
            </div>
        </template>

        <template x-if="exportLoading">
            <div class="loadingFullSizeLayout"><div class="loading loadingSubmit"><span id="spinner"></span><label>{{ __('order.export_excel') }}</label></div></div>
        </template>
    </div>
@stop

@section('script')
    @include('admin::pages.report.partials.excel-assets')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('xIncomeExpenseReport', () => ({
                viewMode: @json($viewMode),
                grouping: @json($grouping),
                filterValues: {},
                exportLoading: false,
                showDetailModal: false,
                modalLoading: false,
                modalTitle: '',
                detailRows: [],
                detailSummary: {},
                detailsUrl: @json(route('admin-report-income-expense-details', ['period' => '__PERIOD__'])),
                formId: @json($formId),

                init() {
                    this.$nextTick(() => {
                        this.initDatepickers();
                        if (!window.jQuery || !$.fn.select2) return;

                        const $form = $(this.$refs.filterForm);
                        $form.find('select.select2').each((index, element) => {
                            const $select = $(element);
                            this.filterValues[element.name] = $select.val() || '';
                            if (!$select.hasClass('select2-hidden-accessible')) {
                                $select.select2({
                                    placeholder: $select.find('option[value=""]').first().text(),
                                    width: '100%'
                                });
                            }

                            $select.off('.incomeExpenseReport')
                                .on('select2:open.incomeExpenseReport', function () {
                                if (typeof window.$select2FocusInputSearch === 'function') {
                                    window.$select2FocusInputSearch();
                                }
                            }).on('change.incomeExpenseReport select2:select.incomeExpenseReport select2:clear.incomeExpenseReport select2:unselect.incomeExpenseReport', () => {
                                this.filterValues[element.name] = $select.val() || '';
                            });
                        });
                    });
                },

                initDatepickers() {
                    if (!window.jQuery || !$.fn.datepicker || !this.$refs.fromDate || !this.$refs.toDate) return;
                    const $from = $(this.$refs.fromDate);
                    const $to = $(this.$refs.toDate);
                    if ($from.hasClass('hasDatepicker') || $to.hasClass('hasDatepicker')) return;

                    const options = {
                        dateFormat: 'yy-mm-dd',
                        changeYear: true,
                        changeMonth: true,
                        gotoCurrent: true,
                        yearRange: '-50:+10',
                        beforeShow: function (input, instance) {
                            instance.dpDiv.addClass('income-expense-report-datepicker');
                        },
                        onClose: function (dateText, instance) {
                            instance.dpDiv.removeClass('income-expense-report-datepicker');
                        }
                    };

                    $from.datepicker({
                        ...options,
                        onSelect: function (selected) {
                            $to.datepicker('option', 'minDate', selected);
                            $from.trigger('change');
                        }
                    }).on('change', function () {
                        $to.datepicker('option', 'minDate', $from.val() ? $from.datepicker('getDate') : null);
                    });

                    $to.datepicker({
                        ...options,
                        onSelect: function (selected) {
                            $from.datepicker('option', 'maxDate', selected);
                            $to.trigger('change');
                        }
                    }).on('change', function () {
                        $from.datepicker('option', 'maxDate', $to.val() ? $to.datepicker('getDate') : null);
                    });

                    if ($from.val()) $to.datepicker('option', 'minDate', $from.datepicker('getDate'));
                    if ($to.val()) $from.datepicker('option', 'maxDate', $to.datepicker('getDate'));
                },

                resetFilter(name, defaultValue = '') {
                    $(this.$refs.filterForm).find(`select[name="${name}"]`).val(defaultValue).trigger('change');
                },

                getExportParams() {
                    const params = new URLSearchParams(window.location.search);

                    if (window.MDI && Array.isArray(window.MDI.tabs) && window.MDI.activeTabKey) {
                        const currentTab = window.MDI.tabs.find(tab => tab.key === window.MDI.activeTabKey);
                        if (currentTab?.url?.includes('?')) {
                            const tabParams = new URLSearchParams(currentTab.url.split('?')[1]);
                            for (const [key, value] of tabParams.entries()) {
                                if (value !== '' && !params.has(key)) params.set(key, value);
                            }
                        }
                    }

                    const initialQuery = @json(request()->query());
                    if (initialQuery && typeof initialQuery === 'object') {
                        for (const [key, value] of Object.entries(initialQuery)) {
                            if (value !== null && value !== undefined && value !== '' && !params.has(key)) params.set(key, value);
                        }
                    }

                    const form = this.$refs.filterForm || document.getElementById(this.formId);
                    if (form) {
                        for (const [key, value] of new FormData(form).entries()) {
                            const trimmed = typeof value === 'string' ? value.trim() : value;
                            if (trimmed !== null && trimmed !== undefined && trimmed !== '') params.set(key, trimmed);
                            else params.delete(key);
                        }
                    }

                    for (const [key, value] of Object.entries(this.filterValues || {})) {
                        const normalized = typeof value === 'string' ? value.trim() : value;
                        if (normalized) params.set(key, normalized);
                        else params.delete(key);
                    }

                    if (this.viewMode === 'daily') {
                        const fromDate = this.$refs.fromDate?.value?.trim();
                        const toDate = this.$refs.toDate?.value?.trim();
                        if (fromDate) params.set('from_date', fromDate); else params.delete('from_date');
                        if (toDate) params.set('to_date', toDate); else params.delete('to_date');
                    }

                    params.set('view_mode', this.viewMode);
                    params.set('grouping', this.grouping);
                    params.delete('page');
                    return params;
                },

                async openPeriodDetails(period) {
                    this.modalTitle = @json(__('income_expense_report.modal.title', ['period' => '__PERIOD__'])).replace('__PERIOD__', period);
                    this.showDetailModal = true;
                    this.modalLoading = true;
                    this.detailRows = [];
                    this.detailSummary = {};
                    try {
                        const params = this.getExportParams();
                        const url = this.detailsUrl.replace('__PERIOD__', encodeURIComponent(period));
                        const response = await Axios.get(url + '?' + params.toString(), { headers: { Accept: 'application/json' } });
                        this.modalTitle = @json(__('income_expense_report.modal.title', ['period' => '__LABEL__'])).replace('__LABEL__', response.data.period_label || period);
                        this.detailRows = response.data.rows || [];
                        this.detailSummary = response.data.summary || {};
                    } catch (error) {
                        console.error('Failed to load income and expense details:', error);
                        window.alert(@json(__('income_expense_report.modal.load_error')));
                        this.showDetailModal = false;
                    } finally {
                        this.modalLoading = false;
                    }
                },

                closeDetails() {
                    this.showDetailModal = false;
                    this.detailRows = [];
                    this.detailSummary = {};
                },

                @include('admin::pages.report.partials.excel-request')

                async excel() {
                    this.exportLoading = true;
                    try {
                        const reportData = await this.requestReportExport(this.getExportParams());
                        await this.runExcelExport(reportData);
                    } catch (error) {
                        this.showReportExportError(error);
                    } finally {
                        this.exportLoading = false;
                    }
                },

                async exportExcel() {
                    return this.excel();
                },

                async runExcelExport(reportData) {
                    const workbook = new ExcelJS.Workbook();
                    const summarySheet = workbook.addWorksheet(@json(__('income_expense_report.excel.summary_sheet')));
                    summarySheet.columns = [
                        { header: @json(__('income_expense_report.excel.metric')), key: 'metric', width: 34 },
                        { header: @json(__('income_expense_report.excel.value')), key: 'value', width: 22 }
                    ];
                    summarySheet.addRow({ metric: @json(__('income_expense_report.excel.report_period')), value: `${reportData.from_date || ''} - ${reportData.to_date || ''}` });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.total_income')), value: Number(reportData.summary?.total_income || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.sales_income')), value: Number(reportData.summary?.sales_income || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.other_income')), value: Number(reportData.summary?.other_income || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.staff_expenses')), value: Number(reportData.summary?.staff_expenses || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.stock_purchases')), value: Number(reportData.summary?.stock_purchase_expenses || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.total_outflow')), value: Number(reportData.summary?.total_expenses || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.kpi.net_cash_movement')), value: Number(reportData.summary?.net_cash_movement || 0) });
                    summarySheet.addRow({ metric: @json(__('income_expense_report.excel.transactions_count')), value: Number(reportData.summary?.transactions_count || 0) });
                    summarySheet.getRow(1).font = { bold: true };
                    summarySheet.getRow(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE2E8F0' } };
                    for (let rowIndex = 3; rowIndex <= 9; rowIndex++) summarySheet.getCell(rowIndex, 2).numFmt = '$#,##0.00;-$#,##0.00';

                    const worksheet = workbook.addWorksheet(@json(__('income_expense_report.excel.transactions_sheet')));
                    const rows = Array.isArray(reportData.rows) ? reportData.rows : [];
                    if (this.grouping === 'grouped') {
                        worksheet.columns = [
                            { header: @json(__('income_expense_report.excel.period')), key: 'period_label', width: 20 },
                            { header: @json(__('income_expense_report.excel.transactions')), key: 'transactions_count', width: 15 },
                            { header: @json(__('income_expense_report.excel.sales_income')), key: 'sales_income', width: 18 },
                            { header: @json(__('income_expense_report.excel.other_income')), key: 'other_income', width: 18 },
                            { header: @json(__('income_expense_report.excel.total_income')), key: 'total_income', width: 18 },
                            { header: @json(__('income_expense_report.excel.staff_expenses')), key: 'staff_expenses', width: 18 },
                            { header: @json(__('income_expense_report.excel.stock_purchases')), key: 'stock_purchase_expenses', width: 18 },
                            { header: @json(__('income_expense_report.excel.total_expenses')), key: 'total_expenses', width: 18 },
                            { header: @json(__('income_expense_report.excel.net_movement')), key: 'net_cash_movement', width: 20 }
                        ];
                        rows.forEach(row => worksheet.addRow(row));
                    } else {
                        worksheet.columns = [
                            { header: @json(__('income_expense_report.excel.index')), key: 'index', width: 8 },
                            { header: @json(__('income_expense_report.excel.date')), key: 'transaction_date', width: 15 },
                            { header: @json(__('income_expense_report.excel.source')), key: 'source_label', width: 22 },
                            { header: @json(__('income_expense_report.excel.reference')), key: 'reference', width: 22 },
                            { header: @json(__('income_expense_report.excel.description')), key: 'description', width: 36 },
                            { header: @json(__('income_expense_report.excel.shop')), key: 'shop_name', width: 22 },
                            { header: @json(__('income_expense_report.excel.payment_method')), key: 'payment_method', width: 18 },
                            { header: @json(__('income_expense_report.excel.expense_type')), key: 'expense_type_label', width: 18 },
                            { header: @json(__('income_expense_report.excel.income')), key: 'income_amount', width: 16 },
                            { header: @json(__('income_expense_report.excel.expense')), key: 'expense_amount', width: 16 },
                            { header: @json(__('income_expense_report.excel.net_movement')), key: 'net_amount', width: 18 }
                        ];
                        rows.forEach(row => worksheet.addRow(row));
                    }
                    worksheet.getRow(1).font = { bold: true };
                    worksheet.getRow(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE2E8F0' } };
                    const moneyKeys = this.grouping === 'grouped'
                        ? ['sales_income', 'other_income', 'total_income', 'staff_expenses', 'stock_purchase_expenses', 'total_expenses', 'net_cash_movement']
                        : ['income_amount', 'expense_amount', 'net_amount'];
                    for (const key of moneyKeys) {
                        const column = worksheet.columns.findIndex(item => item.key === key) + 1;
                        for (let rowIndex = 2; rowIndex <= worksheet.rowCount; rowIndex++) {
                            worksheet.getCell(rowIndex, column).numFmt = '$#,##0.00;-$#,##0.00';
                        }
                    }

                    const buffer = await workbook.xlsx.writeBuffer();
                    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
                    const filename = 'Income_Expense_' + moment().format('YYYY_MM_DD_HHmmss') + '.xlsx';
                    saveAs(blob, filename);
                }
            }));
        });
    </script>
@stop
