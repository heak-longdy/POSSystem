@extends('admin::shared.layout')
@section('layout')
    @include('admin::pages.report.customerRemaining.styles')
    <style>
        .stock-on-hand-report .filter-form-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
        }

        .stock-on-hand-report .filter-form-grid > .filter-field-wrap {
            flex: 1 1 170px;
            min-width: 0;
        }

        .stock-on-hand-report .filter-actions-wrap {
            display: flex;
            flex: 0 1 auto;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            height: auto;
            min-height: 43px;
            max-width: 100%;
        }

        .stock-on-hand-report .filter-actions-wrap > .btn-filter-search,
        .stock-on-hand-report .filter-actions-wrap > .btn-filter-reset {
            flex-shrink: 0;
            white-space: nowrap;
        }

        .stock-on-hand-report .btn-filter-search {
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

        .stock-on-hand-report .btn-filter-search:hover {
            background: #1d4ed8 !important;
        }

        .stock-on-hand-report .btn-filter-search .bx {
            font-size: 18px !important;
            margin: 0 !important;
            line-height: 1 !important;
        }

        .stock-on-hand-report .btn-filter-reset {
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

        .stock-on-hand-report .btn-filter-reset:hover {
            background: #e2e8f0 !important;
            color: #0f172a !important;
        }

        .stock-on-hand-report .btn-filter-reset .bx {
            font-size: 18px !important;
            margin: 0 !important;
            line-height: 1 !important;
        }
    </style>

    @include('admin::shared.header', ['header_name' => __('stock_on_hand_report.title')])

    @php
        $queryBase = array_filter([
            'shop_id' => $filters['shop_id'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'product_id' => $filters['product_id'] ?? null,
            'stock_status' => ($filters['stock_status'] ?? 'all') !== 'all' ? $filters['stock_status'] : null,
            'search' => ($filters['search'] ?? '') !== '' ? $filters['search'] : null,
        ], fn ($v) => $v !== null && $v !== '');
        $byShopUrl = route('admin-' . $routeName . '-index', array_merge($queryBase, ['grouping' => 'by_shop']));
        $byProductUrl = route('admin-' . $routeName . '-index', array_merge($queryBase, ['grouping' => 'by_product']));
        $reloadUrl = route('admin-' . $routeName . '-index', array_merge($queryBase, ['grouping' => $grouping]));
        $formatMoney = fn ($amount) => $amount < 0 ? '-$' . number_format(abs((float) $amount), 2) : '$' . number_format((float) $amount, 2);
    @endphp

    <div class="content-wrapper customer-remaining-report stock-on-hand-report" x-data="xStockOnHandReport">
        <div class="header box-shadow-bottom">
            <div class="header-tab">
                <div class="header-tab-wrapper">
                    <div class="menu-row">
                        <div class="tabs">
                            <a href="{{ $byShopUrl }}" class="{{ $grouping === 'by_shop' ? 'tabActive' : '' }}" @if ($grouping === 'by_shop') aria-current="page" @endif>
                                <i class="bx bx-store"></i> {{ __('stock_on_hand_report.tab.by_shop') }}
                            </a>
                            <a href="{{ $byProductUrl }}" class="{{ $grouping === 'by_product' ? 'tabActive' : '' }}" @if ($grouping === 'by_product') aria-current="page" @endif>
                                <i class="bx bx-box"></i> {{ __('stock_on_hand_report.tab.by_product') }}
                            </a>
                        </div>
                    </div>
                </div>
                <div class="header-action-button">
                    @can('report-stock-on-hand-excel')
                        <button type="button" class="btn-excel-export" @click="excel()" :disabled="exportLoading">
                            <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px">
                                <path d="M252.31-180Q222-180 201-201q-21-21-21-51.31v-78.46q0-12.77 8.62-21.38 8.61-8.62 21.38-8.62t21.38 8.62q8.62 8.61 8.62 21.38v78.46q0 4.62 3.85 8.46 3.84 3.85 8.46 3.85h455.38q4.62 0 8.46-3.85 3.85-3.84 3.85-8.46v-78.46q0-12.77 8.62-21.38 8.61-8.62 21.38-8.62t21.38 8.62q8.62 8.61 8.62 21.38v78.46Q780-222 759-201q-21 21-51.31 21H252.31ZM450-664.46l-76.92 76.92q-8.93 8.92-21.19 8.81-12.27-.12-21.58-9.43-8.69-9.3-9-21.07-.31-11.77 9-21.08l124.38-124.38q5.62-5.62 11.85-7.92 6.23-2.31 13.46-2.31t13.46 2.31q6.23 2.3 11.85 7.92l124.38 124.38q8.92 8.92 8.81 20.89-.12 11.96-8.81 21.26-9.31 9.31-21.38 9.62-12.08.31-21.39-9L510-664.46v306q0 12.77-8.62 21.38-8.61 8.62-21.38 8.62t-21.38-8.62q-8.62-8.61-8.62-21.38v-306Z"/>
                            </svg>
                            <span x-text="exportLoading ? @js(__('stock_on_hand_report.excel.exporting')) : @js(__('global.button.export'))">{{ __('global.button.export') }}</span>
                        </button>
                    @endcan
                    <button type="button" s-click-link="{{ $reloadUrl }}">
                        <i class="bx bx-refresh"></i><span>{{ __('sales_report.button.reload') }}</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="content-body" style="padding: 14px 20px 24px;">
            @if ($errors->any())
                <div class="report-error" role="alert">{{ $errors->first() }}</div>
            @endif

            <div class="report-filter-panel">
                <form id="stockOnHandFilterForm" x-ref="filterForm" method="GET" action="{{ route('admin-' . $routeName . '-index') }}">
                    <input type="hidden" name="grouping" value="{{ $grouping }}">
                    <div class="filter-form-grid">
                        @foreach ([
                            'shop_id' => ['shop', 'all_shops', $shops],
                            'category_id' => ['category', 'all_categories', $categories],
                            'product_id' => ['product', 'all_products', $products],
                        ] as $field => [$label, $placeholder, $options])
                            <div class="filter-field-wrap" x-id="['soh-{{ $field }}']">
                                <label :for="$id('soh-{{ $field }}')">{{ __('stock_on_hand_report.filters.' . $label) }}</label>
                                <div class="select2Group">
                                    <select name="{{ $field }}" :id="$id('soh-{{ $field }}')" class="SelectField filter-select select2">
                                        <option value="">{{ __('stock_on_hand_report.filters.' . $placeholder) }}</option>
                                        @foreach ($options as $option)
                                            <option value="{{ $option->id }}" @selected(($filters[$field] ?? null) == $option->id)>
                                                {{ $option->name }}{{ !empty($option->code) ? ' (' . $option->code . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <div class="select2Reset" x-show="filterValues.{{ $field }}" @click.stop="resetFilter('{{ $field }}')" @keydown.enter.prevent="resetFilter('{{ $field }}')" role="button" tabindex="0" aria-label="{{ __('global.button.reset') }}" style="display: none;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                        <div class="filter-field-wrap" x-id="['soh-stock_status']">
                            <label :for="$id('soh-stock_status')">{{ __('stock_on_hand_report.filters.stock_status') }}</label>
                            <div class="select2Group">
                                <select name="stock_status" :id="$id('soh-stock_status')" class="SelectField filter-select select2">
                                    <option value="">{{ __('stock_on_hand_report.filters.all_statuses') }}</option>
                                    <option value="in_stock" @selected(($filters['stock_status'] ?? 'all') === 'in_stock')>{{ __('stock_on_hand_report.stock_statuses.in_stock') }}</option>
                                    <option value="low_stock" @selected(($filters['stock_status'] ?? 'all') === 'low_stock')>{{ __('stock_on_hand_report.stock_statuses.low_stock', ['threshold' => $lowStockThreshold]) }}</option>
                                    <option value="out_of_stock" @selected(($filters['stock_status'] ?? 'all') === 'out_of_stock')>{{ __('stock_on_hand_report.stock_statuses.out_of_stock') }}</option>
                                    <option value="negative" @selected(($filters['stock_status'] ?? 'all') === 'negative')>{{ __('stock_on_hand_report.stock_statuses.negative') }}</option>
                                </select>
                                <div class="select2Reset" x-show="filterValues.stock_status" @click.stop="resetFilter('stock_status')" @keydown.enter.prevent="resetFilter('stock_status')" role="button" tabindex="0" aria-label="{{ __('global.button.reset') }}" style="display: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="m16.192 6.344-4.243 4.242-4.242-4.242-1.414 1.414L10.535 12l-4.242 4.242 1.414 1.414 4.242-4.242 4.243 4.242 1.414-1.414L13.364 12l4.242-4.242z"></path></svg>
                                </div>
                            </div>
                        </div>

                        <div class="filter-field-wrap" x-id="['soh-search']">
                            <label :for="$id('soh-search')">{{ __('stock_on_hand_report.filters.search') }}</label>
                            <input type="text" :id="$id('soh-search')" class="filter-input" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('stock_on_hand_report.filters.search_placeholder') }}">
                        </div>

                        <div class="filter-actions-wrap">
                            <button type="submit" class="btn-filter-search"><i class="bx bx-search"></i><span>{{ __('sales_report.button.filter') }}</span></button>
                            <a href="{{ route('admin-' . $routeName . '-index', ['grouping' => $grouping]) }}" class="btn-filter-reset"><i class="bx bx-reset"></i><span>{{ __('sales_report.button.reset') }}</span></a>
                        </div>
                    </div>
                </form>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-icon-wrap indigo"><i class="bx bx-package"></i></div>
                    <div class="kpi-info">
                        <div class="kpi-title">{{ __('stock_on_hand_report.kpi.product_count') }}</div>
                        <div class="kpi-value">{{ number_format($summary->product_count) }}</div>
                        <div class="kpi-sub">{{ __('stock_on_hand_report.kpi.shop_count_sub', ['count' => number_format($summary->shop_count)]) }}</div>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrap primary"><i class="bx bx-layer"></i></div>
                    <div class="kpi-info">
                        <div class="kpi-title">{{ __('stock_on_hand_report.kpi.total_stock') }}</div>
                        <div class="kpi-value text-primary">{{ $summary->formatted_total_stock }}</div>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrap purple"><i class="bx bx-purchase-tag-alt"></i></div>
                    <div class="kpi-info">
                        <div class="kpi-title">{{ __('stock_on_hand_report.kpi.total_cost') }}</div>
                        <div class="kpi-value">{{ $formatMoney($summary->total_cost) }}</div>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrap success"><i class="bx bx-dollar-circle"></i></div>
                    <div class="kpi-info">
                        <div class="kpi-title">{{ __('stock_on_hand_report.kpi.total_amount') }}</div>
                        <div class="kpi-value text-success">{{ $formatMoney($summary->total_amount) }}</div>
                        <div class="kpi-sub">{{ __('stock_on_hand_report.kpi.estimated_margin', ['amount' => $formatMoney($summary->estimated_margin)]) }}</div>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon-wrap {{ ($summary->low_stock_count + $summary->out_of_stock_count) > 0 ? 'warning' : 'success' }}"><i class="bx bx-error"></i></div>
                    <div class="kpi-info">
                        <div class="kpi-title">{{ __('stock_on_hand_report.kpi.low_out_alerts') }}</div>
                        <div class="kpi-value {{ ($summary->out_of_stock_count > 0) ? 'text-danger' : '' }}">{{ number_format($summary->low_stock_count + $summary->out_of_stock_count) }}</div>
                        <div class="kpi-sub">{{ __('stock_on_hand_report.kpi.alerts_sub', ['low' => number_format($summary->low_stock_count), 'out' => number_format($summary->out_of_stock_count)]) }}</div>
                    </div>
                </div>
            </div>

            <p class="report-description">{{ __('stock_on_hand_report.description') }}</p>

            <div class="report-table-card">
                <div class="table-custom-header">
                    <h4>
                        <i class="bx {{ $grouping === 'by_product' ? 'bx-box' : 'bx-store' }}"></i>
                        {{ __('stock_on_hand_report.title') }}
                    </h4>
                    <span class="report-count">{{ __('customer_remaining_report.results', ['from' => $rows->firstItem() ?? 0, 'to' => $rows->lastItem() ?? 0, 'total' => number_format($rows->total())]) }}</span>
                </div>
                <div class="table-responsive-custom">
                    <table class="report-data-table">
                        <thead>
                            <tr>
                                <th scope="col" class="text-center" style="width: 45px;">{{ __('stock_on_hand_report.table.no') }}</th>
                                @if ($grouping === 'by_shop')
                                    <th scope="col">{{ __('stock_on_hand_report.table.shop') }}</th>
                                @endif
                                <th scope="col">{{ __('stock_on_hand_report.table.product_code') }}</th>
                                <th scope="col">{{ __('stock_on_hand_report.table.product') }}</th>
                                <th scope="col">{{ __('stock_on_hand_report.table.category') }}</th>
                                <th scope="col">{{ __('stock_on_hand_report.table.uom') }}</th>
                                @if ($grouping === 'by_product')
                                    <th scope="col" class="text-center">{{ __('stock_on_hand_report.table.shop_count') }}</th>
                                @endif
                                <th scope="col" class="text-right">{{ __('stock_on_hand_report.table.current_stock') }}</th>
                                <th scope="col" class="text-right">{{ __('stock_on_hand_report.table.unit_cost') }}</th>
                                <th scope="col" class="text-right">{{ __('stock_on_hand_report.table.total_cost') }}</th>
                                <th scope="col" class="text-right">{{ __('stock_on_hand_report.table.unit_price') }}</th>
                                <th scope="col" class="text-right">{{ __('stock_on_hand_report.table.total_amount') }}</th>
                                <th scope="col" class="text-right">{{ __('stock_on_hand_report.table.estimated_margin') }}</th>
                                <th scope="col" class="text-center">{{ __('stock_on_hand_report.table.stock_status') }}</th>
                                <th scope="col">{{ __('stock_on_hand_report.table.updated_at') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    <td class="text-center">{{ $rows->firstItem() + $loop->index }}</td>
                                    @if ($grouping === 'by_shop')
                                        <td>{{ $row->shop_name ?: '—' }}</td>
                                    @endif
                                    <td>{{ $row->product_code }}</td>
                                    <td class="report-name">{{ $row->product_name }}</td>
                                    <td>{{ $row->category_name }}</td>
                                    <td>{{ $row->uom_name }}</td>
                                    @if ($grouping === 'by_product')
                                        <td class="text-center">{{ number_format($row->shop_count) }}</td>
                                    @endif
                                    <td class="text-right font-weight-bold {{ $row->current_stock <= 0 ? 'text-danger' : '' }}">{{ $row->formatted_current_stock }}</td>
                                    <td class="text-right">{{ $formatMoney($row->unit_cost) }}</td>
                                    <td class="text-right font-weight-bold">{{ $formatMoney($row->total_cost) }}</td>
                                    <td class="text-right">{{ $formatMoney($row->unit_price) }}</td>
                                    <td class="text-right text-success font-weight-bold">{{ $formatMoney($row->total_amount) }}</td>
                                    <td class="text-right {{ $row->estimated_margin < 0 ? 'text-danger' : 'text-primary' }} font-weight-bold">{{ $formatMoney($row->estimated_margin) }}</td>
                                    <td class="text-center">
                                        <span class="status-badge {{ $row->stock_status_badge }}">{{ $row->stock_status_label }}</span>
                                    </td>
                                    <td class="report-nowrap">{{ $row->updated_at_formatted }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="14">
                                        <div class="empty-placeholder">
                                            <i class="bx bx-box"></i>
                                            <p>{{ __('stock_on_hand_report.table.empty') }}</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($rows->count() > 0)
                            <tfoot>
                                <tr>
                                    <td colspan="6">{{ __('stock_on_hand_report.table.total') }}</td>
                                    <td class="text-right">{{ $summary->formatted_total_stock }}</td>
                                    <td></td>
                                    <td class="text-right">{{ $formatMoney($summary->total_cost) }}</td>
                                    <td></td>
                                    <td class="text-right text-success">{{ $formatMoney($summary->total_amount) }}</td>
                                    <td class="text-right text-primary">{{ $formatMoney($summary->estimated_margin) }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
                @include('admin::pages.report.customerRemaining.pagination', ['paginator' => $rows])
            </div>

            <p class="report-note">{{ __('stock_on_hand_report.note', ['threshold' => $lowStockThreshold]) }}</p>
        </div>

        <template x-if="exportLoading">
            <div class="loadingFullSizeLayout">
                <div class="loading loadingSubmit">
                    <span id="spinner"></span>
                    <label>{{ __('order.export_excel') }}</label>
                </div>
            </div>
        </template>
    </div>
@stop

@section('script')
    @include('admin::pages.report.partials.excel-assets')
    @include('admin::pages.report.stockOnHand.script')
@stop
