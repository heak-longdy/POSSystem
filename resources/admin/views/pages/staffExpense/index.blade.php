@extends('admin::shared.layout')
@section('layout')
    @include('admin::shared.header', ['header_name' => __('staff_expense.title')])
    <style>
        .staff-expense-listing-wrapper .header {
            z-index: 100 !important;
            overflow: visible !important;
        }
        .staff-expense-listing-wrapper .header-tab {
            min-width: 0;
            max-width: 100%;
        }
        .staff-expense-listing-wrapper .header-tab > *,
        .staff-expense-listing-wrapper .header-action-button > * {
            flex-shrink: 0;
        }
        .staff-expense-listing-wrapper .header-action-button,
        .staff-expense-listing-wrapper .header-action-button .filter {
            overflow: visible !important;
        }
        .staff-expense-listing-wrapper .header .header-action-button .filter {
            display: flex;
            align-items: center;
            gap: 6px;
            position: relative;
        }
        .staff-expense-listing-wrapper .filter-search-input {
            height: 43px;
            width: 100%;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            padding: 0 12px;
            box-sizing: border-box;
            font-size: 12.5px;
            font-weight: 500;
            color: #0f172a;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .staff-expense-listing-wrapper .filter-search-input:focus {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12) !important;
        }
        .staff-expense-listing-wrapper .filter-search-input::placeholder {
            color: #8892a0 !important;
        }

        /* Advanced Filter Button */
        .staff-expense-listing-wrapper .advanced-filter-container {
            position: relative;
            display: inline-flex;
            align-items: center;
            z-index: 50;
        }
        .staff-expense-listing-wrapper .btn-advanced-filter {
            height: 38px;
            border-radius: 20px;
            border: 1px solid rgba(152, 152, 152, 0.35);
            background: #ffffff;
            color: #475569;
            font-size: 13px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 0 12px 0 14px;
            cursor: pointer;
            transition: all 0.2s ease;
            outline: none;
        }
        .staff-expense-listing-wrapper .btn-advanced-filter:hover {
            background: #f8fafc;
            border-color: #3b82f6;
            color: #2563eb;
        }
        .staff-expense-listing-wrapper .btn-advanced-filter.active,
        .staff-expense-listing-wrapper .btn-advanced-filter.open {
            background: #eff6ff;
            border-color: #3b82f6;
            color: #2563eb;
        }
        .staff-expense-listing-wrapper .btn-advanced-filter .advanced-filter-badge {
            background: #2563eb;
            color: #ffffff;
            font-size: 11px;
            font-weight: 600;
            border-radius: 10px;
            padding: 1px 6px;
            line-height: 1.2;
        }

        /* Advanced Filter Popover */
        .staff-expense-listing-wrapper .advanced-filter-popover {
            position: fixed;
            width: 370px;
            max-width: calc(100vw - 16px);
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
            z-index: 1050;
            padding: 16px;
            box-sizing: border-box;
            text-align: left;
        }
        .staff-expense-listing-wrapper .filter-popover-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 10px;
            margin-bottom: 14px;
            border-bottom: 1px solid #f1f5f9;
        }
        .staff-expense-listing-wrapper .filter-popover-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13.5px;
            font-weight: 600;
            color: #1e293b;
        }
        .staff-expense-listing-wrapper .filter-popover-title i {
            font-size: 16px;
            color: #2563eb;
        }
        .staff-expense-listing-wrapper .filter-popover-count {
            font-size: 11px;
            font-weight: 600;
            background: #dbeafe;
            color: #1e40af;
            padding: 2px 7px;
            border-radius: 10px;
        }
        .staff-expense-listing-wrapper .filter-popover-close {
            border: none;
            background: transparent;
            color: #94a3b8;
            cursor: pointer;
            border-radius: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            transition: all 0.15s ease;
            margin-left: 0 !important;
            padding: 4px !important;
            min-width: auto !important;
            width: 37px !important;
            height: 35px !important;
        }
        .staff-expense-listing-wrapper .filter-popover-close i.bx {
            margin-right: 0 !important;
        }
        .staff-expense-listing-wrapper .filter-popover-close:hover {
            background: #f1f5f9;
            color: #475569;
        }
        .staff-expense-listing-wrapper .filter-field-group {
            margin-bottom: 14px;
        }
        .staff-expense-listing-wrapper .filter-field-group label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #64748b;
            margin-bottom: 6px;
        }
        .staff-expense-listing-wrapper .filter-dates-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        /* Filter Popover Date Input */
        .staff-expense-listing-wrapper .filter-date-input {
            position: relative !important;
            cursor: pointer;
            width: 100%;
        }
        .staff-expense-listing-wrapper .filter-date-input input.filter-input {
            width: 100% !important;
            height: 43px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 7px !important;
            padding: 0 36px 0 12px !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            color: #0f172a !important;
            background: #ffffff !important;
            box-sizing: border-box !important;
            outline: none !important;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .staff-expense-listing-wrapper .filter-date-input input.filter-input:focus {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12) !important;
        }
        .staff-expense-listing-wrapper .filter-date-input i.bx-calendar {
            position: absolute !important;
            right: 12px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            font-size: 18px !important;
            color: #64748b !important;
            pointer-events: none !important;
            line-height: 1 !important;
        }

        /* Filter Popover Footer */
        .staff-expense-listing-wrapper .filter-popover-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }
        .staff-expense-listing-wrapper .btn-popover-reset {
            height: 38px;
            margin-left: 0 !important;
            padding: 0 14px !important;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 12.5px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .staff-expense-listing-wrapper .btn-popover-reset:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .staff-expense-listing-wrapper .btn-popover-apply {
            height: 38px;
            margin-left: 0 !important;
            padding: 0 16px !important;
            background: #2563eb;
            color: #ffffff;
            border: none;
            border-radius: 7px;
            font-size: 12.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .staff-expense-listing-wrapper .btn-popover-apply:hover {
            background: #1d4ed8;
            color: #ffffff;
        }

        /* Standard Select2 Field Wrapper inside Filter Popover */
        .staff-expense-listing-wrapper .select2Group {
            width: 100% !important;
            position: relative !important;
        }
        .staff-expense-listing-wrapper .select2Group select,
        .staff-expense-listing-wrapper .select2Group .SelectField {
            width: 100% !important;
            height: 43px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 7px !important;
            padding: 0 10px !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            color: #334155 !important;
            background: #ffffff !important;
            outline: none !important;
            transition: border-color 0.15s ease, box-shadow 0.15s ease !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2.select2-container {
            width: 100% !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2-container .select2-selection--single {
            height: 43px !important;
            border-radius: 7px !important;
            border: 1px solid #cbd5e1 !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            padding: 0 10px !important;
            box-shadow: none !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2-container--open .select2-selection--single,
        .staff-expense-listing-wrapper .select2Group .select2-container--focus .select2-selection--single,
        .staff-expense-listing-wrapper .select2Group .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12) !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #334155 !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            line-height: normal !important;
            padding-left: 0 !important;
            padding-right: 28px !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 100% !important;
            top: 0 !important;
            right: 8px !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2Reset {
            position: absolute !important;
            top: 50% !important;
            right: 26px !important;
            transform: translateY(-50%) !important;
            cursor: pointer !important;
            z-index: 2 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2Reset[style*="display: none"],
        .staff-expense-listing-wrapper .select2Group .select2Reset[style*="display:none"],
        .staff-expense-listing-wrapper .select2Group .select2Reset[x-cloak] {
            display: none !important;
        }
        .staff-expense-listing-wrapper .select2-container--default .select2-selection--single .select2-selection__clear {
            display: none !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2Reset svg {
            fill: #94a3b8 !important;
            width: 18px !important;
            height: 18px !important;
            background: #ffffff !important;
            border-radius: 50% !important;
            transition: fill 0.15s ease !important;
        }
        .staff-expense-listing-wrapper .select2Group .select2Reset:hover svg {
            fill: #ef4444 !important;
        }

        /* Reset / Clear button */
        .staff-expense-listing-wrapper .btn-clear-filter {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 39px;
            border-radius: 7px;
            background: #fee2e2;
            color: #ef4444;
            text-decoration: none;
            transition: all 0.15s ease;
            margin-left: 2px;
            border: 1px solid #fca5a5;
            align-self: center;
            cursor: pointer;
            flex-shrink: 0;
        }
        .staff-expense-listing-wrapper .btn-clear-filter:hover {
            background: #fecaca;
            color: #b91c1c;
            transform: scale(1.05);
        }

        /* Scoped UI Datepicker Popup Elevation */
        #ui-datepicker-div.staff-expense-datepicker {
            z-index: 9999 !important;
        }
    </style>
    <div class="content-wrapper staff-expense-listing-wrapper" id="app" x-data="xIndex">
        @php
            $staffExpenseTabQuery = request()->except(['page']);
            $staffExpenseTabUrl = function ($tabStatus) use ($routeName, $staffExpenseTabQuery) {
                $url = route('admin-' . $routeName . '-list', $tabStatus);
                return empty($staffExpenseTabQuery) ? $url : $url . '?' . http_build_query($staffExpenseTabQuery);
            };
        @endphp
        @component('admin::components.listingData', [
            'routeName' => $routeName,
            'createName' => __('staff_expense.button.record_expense'),
            'createPermission' => 'staff-expense-create',
            'filterStatus' => false,
            'filterView' => 'admin::pages.staffExpense.filter',
            'filterData' => [
                'status' => $status,
                'routeName' => $routeName,
                'types' => $types ?? \App\Models\StaffExpense::expenseTypeOptions(),
            ],
            'showSearch' => true,
            'showSearchButton' => false,
            'showTabs' => true,
            'tabs' => [
                [
                    'label' => __('global.tab.active'),
                    'icon' => 'bx bx-data',
                    'url' => $staffExpenseTabUrl(1),
                    'active' => (string) $status === '1',
                ],
                [
                    'label' => __('global.tab.disable'),
                    'icon' => 'bx bx-navigation',
                    'url' => $staffExpenseTabUrl(2),
                    'active' => (string) $status === '2',
                ],
                [
                    'label' => __('global.tab.trash'),
                    'icon' => 'bx bx-trash-alt',
                    'url' => $staffExpenseTabUrl('trash'),
                    'active' => (string) $status === 'trash',
                ],
            ],
            'exportAction' => 'excel()',
            'exportLabel' => __('global.button.export'),
            'exportUrl' => $exportUrl ?? '',
            'data' => $data,
            'status' => $status,
            'tbHeader' => [
                ['field' => 'index', 'title' => __('global.table.no'), 'class' => '', 'colVal' => 5],
                ['field' => 'staff_name', 'title' => __('staff_expense.table.staff_name'), 'class' => 'text left', 'colVal' => 15],
                ['field' => 'shop_name', 'title' => __('staff_expense.table.shop'), 'class' => 'text left', 'colVal' => 12],
                ['field' => 'type_badge', 'title' => __('staff_expense.table.type'), 'class' => 'text left', 'colVal' => 10],
                ['field' => 'formatted_amount', 'title' => __('staff_expense.table.amount'), 'class' => 'text left', 'colVal' => 12],
                ['field' => 'formatted_date', 'title' => __('staff_expense.table.expense_date'), 'class' => 'text left', 'colVal' => 12],
                ['field' => 'description', 'title' => __('staff_expense.table.remarks'), 'class' => 'text left', 'colVal' => 18],
                ['field' => 'creator_name', 'title' => __('staff_expense.table.recorded_by'), 'class' => 'text left', 'colVal' => 11],
                [
                    'field' => 'action',
                    'title' => '',
                    'class' => '',
                    'colVal' => 5,
                    'actions' => [
                        [
                            'key' => 'active',
                            'action' => [
                                ['url' => 'edit', 'title' => __('global.action.edit'), 'icon' => 'edit', 'type' => 'link'],
                                [
                                    'url' => 'delete',
                                    'title' => __('global.action.delete'),
                                    'icon' => 'Delete',
                                    'class' => 'text-danger',
                                ],
                            ],
                        ],
                        [
                            'key' => 'disable',
                            'action' => [
                                [
                                    'url' => 'status',
                                    'title' => __('global.action.disable'),
                                    'icon' => 'hide_source',
                                    'class' => 'text-danger',
                                ],
                            ],
                        ],
                        [
                            'key' => 'enable',
                            'action' => [['url' => 'status', 'title' => __('global.action.enable'), 'icon' => 'refresh']],
                        ],
                        [
                            'key' => 'trash',
                            'action' => [
                                [
                                    'url' => 'restore',
                                    'title' => __('global.action.restore'),
                                    'icon' => 'settings_backup_restore',
                                ],
                                [
                                    'url' => 'destroy',
                                    'title' => __('global.action.destroy'),
                                    'icon' => 'Delete',
                                    'class' => 'text-danger',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ])
        @endcomponent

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
    <script lang="ts">
        (function() {
            const registerXIndex = () => {
                Alpine.data('xIndex', () => ({
                    exportLoading: false,
                    loading: null,
                    expenseType: @json(request('type') ?? ''),
                    async init() {
                        this.loading = false;
                        this.$nextTick(() => {
                            this.initSelectType();
                            this.initDatepickers();
                        });
                    },
                    initSelectType() {
                        if (!window.jQuery || !$.fn.select2) return;

                        const self = this;
                        const $select = $(this.$root).find('select[name="type"]');
                        if (!$select.length || $select.data('select2')) return;

                        $select.select2({
                            placeholder: @json(__('staff_expense.filter.all_types')),
                            width: '100%'
                        }).on('select2:open', function() {
                            if (typeof window.$select2FocusInputSearch === 'function') {
                                window.$select2FocusInputSearch();
                            }
                        }).on('change select2:select select2:clear select2:unselect', function() {
                            self.expenseType = $(this).val() || '';
                        });
                    },
                    resetExpenseType() {
                        const $select = $(this.$root).find('select[name="type"]');
                        if ($select.length) {
                            $select.val('').trigger('change');
                        }
                        this.expenseType = '';
                    },
                    initDatepickers() {
                        if (!window.jQuery || !$.fn.datepicker) return;

                        const $root = $(this.$root);
                        const $from = $root.find('input[name="from_date"]');
                        const $to = $root.find('input[name="to_date"]');

                        if (!$from.length || !$to.length) return;

                        const options = {
                            dateFormat: 'yy-mm-dd',
                            changeYear: true,
                            changeMonth: true,
                            gotoCurrent: true,
                            yearRange: '-50:+10',
                            beforeShow: function(input, instance) {
                                if (instance && instance.dpDiv) {
                                    instance.dpDiv.addClass('staff-expense-datepicker');
                                } else {
                                    $('#ui-datepicker-div').addClass('staff-expense-datepicker');
                                }
                            },
                            onClose: function(dateText, instance) {
                                if (instance && instance.dpDiv) {
                                    instance.dpDiv.removeClass('staff-expense-datepicker');
                                } else {
                                    $('#ui-datepicker-div').removeClass('staff-expense-datepicker');
                                }
                            }
                        };

                        if ($from.hasClass('hasDatepicker')) {
                            $from.datepicker('destroy');
                        }
                        if ($to.hasClass('hasDatepicker')) {
                            $to.datepicker('destroy');
                        }

                        $from.off('.staffExpenseDatepicker');
                        $to.off('.staffExpenseDatepicker');

                        $from.datepicker({
                            ...options,
                            onSelect: function(selected) {
                                $to.datepicker('option', 'minDate', selected || null);
                            }
                        }).on('change.staffExpenseDatepicker', function() {
                            $to.datepicker('option', 'minDate', $from.datepicker('getDate') || null);
                        });

                        $to.datepicker({
                            ...options,
                            onSelect: function(selected) {
                                $from.datepicker('option', 'maxDate', selected || null);
                            }
                        }).on('change.staffExpenseDatepicker', function() {
                            $from.datepicker('option', 'maxDate', $to.datepicker('getDate') || null);
                        });

                        if ($from.val()) {
                            $to.datepicker('option', 'minDate', $from.datepicker('getDate'));
                        }
                        if ($to.val()) {
                            $from.datepicker('option', 'maxDate', $to.datepicker('getDate'));
                        }
                    },
                    resetAdvancedFilters() {
                        const $root = $(this.$root);
                        const $search = $root.find('form.filter input[name="search"]');
                        const $from = $root.find('form.filter input[name="from_date"]');
                        const $to = $root.find('form.filter input[name="to_date"]');

                        $search.val('');
                        this.resetExpenseType();
                        $from.val('').trigger('change');
                        $to.val('').trigger('change');

                        if ($from.length && $to.length && typeof $.fn.datepicker === 'function') {
                            if ($to.hasClass('hasDatepicker')) {
                                $to.datepicker('option', 'minDate', null);
                            }
                            if ($from.hasClass('hasDatepicker')) {
                                $from.datepicker('option', 'maxDate', null);
                            }
                        }

                        const hasAppliedAdvanced = @json(
                            request()->filled('search') ||
                            request()->filled('type') ||
                            request()->filled('from_date') ||
                            request()->filled('to_date')
                        );
                        if (hasAppliedAdvanced) {
                            const form = (this.$el ? this.$el.closest('form.filter') : null)
                                || (this.$root ? this.$root.querySelector('form.filter') : null);
                            if (form) {
                                if (typeof form.requestSubmit === 'function') {
                                    form.requestSubmit();
                                } else {
                                    form.submit();
                                }
                            }
                        }
                    },
                    @include('admin::pages.report.partials.excel-request')
                    getExportParams() {
                        const params = new URLSearchParams(window.location.search);

                        if (window.MDI && Array.isArray(window.MDI.tabs) && window.MDI.activeTabKey) {
                            const currentTab = window.MDI.tabs.find(t => t.key === window.MDI.activeTabKey);
                            if (currentTab && currentTab.url && currentTab.url.includes('?')) {
                                const tabParams = new URLSearchParams(currentTab.url.split('?')[1]);
                                for (const [key, value] of tabParams.entries()) {
                                    if (value !== '' && !params.has(key)) {
                                        params.set(key, value);
                                    }
                                }
                            }
                        }

                        const initialQuery = @json(request()->query());
                        if (initialQuery && typeof initialQuery === 'object') {
                            for (const [key, value] of Object.entries(initialQuery)) {
                                if (value !== null && value !== undefined && value !== '' && !params.has(key)) {
                                    params.set(key, value);
                                }
                            }
                        }

                        const form = (this.$root ? this.$root.querySelector('form.filter') : null)
                            || document.querySelector('form.filter');
                        if (form) {
                            const formData = new FormData(form);
                            for (const [key, value] of formData.entries()) {
                                const trimmed = typeof value === 'string' ? value.trim() : value;
                                if (trimmed !== null && trimmed !== undefined && trimmed !== '') {
                                    params.set(key, trimmed);
                                } else if (params.has(key)) {
                                    params.delete(key);
                                }
                            }
                        }

                        if (!params.has('status')) {
                            params.set('status', '{{ $status }}');
                        }

                        params.delete('page');

                        return params;
                    },
                    async excel() {
                        this.exportLoading = true;
                        try {
                            const currentParams = this.getExportParams();
                            const reportData = await this.requestReportExport(currentParams);
                            await this.runExcelExport(reportData);
                        } catch (err) {
                            this.showReportExportError(err);
                        } finally {
                            this.exportLoading = false;
                        }
                    },
                    async exportExcel() {
                        return this.excel();
                    },
                    async runExcelExport(reportData) {
                        const workbook = new ExcelJS.Workbook();
                        const sheetName = @json(__('staff_expense.name'));
                        const worksheet = workbook.addWorksheet(sheetName);

                        const rows = Array.isArray(reportData) ? reportData : (reportData?.rows || []);

                        worksheet.columns = [
                            { header: @json(__('global.table.no')), key: 'index', width: 8 },
                            { header: @json(__('staff_expense.table.staff_name')), key: 'staff_name', width: 22 },
                            { header: @json(__('staff_expense.table.shop')), key: 'shop_name', width: 20 },
                            { header: @json(__('staff_expense.table.type')), key: 'type', width: 16 },
                            { header: @json(__('staff_expense.table.amount')), key: 'amount', width: 16 },
                            { header: @json(__('staff_expense.table.expense_date')), key: 'expense_date', width: 16 },
                            { header: @json(__('staff_expense.table.remarks')), key: 'description', width: 30 },
                            { header: @json(__('staff_expense.table.recorded_by')), key: 'created_by', width: 20 },
                            { header: @json(__('global.table.created_at')), key: 'created_at', width: 20 },
                        ];

                        rows.forEach((item, index) => {
                            const typeVal = typeof item?.type === 'object' && item?.type !== null
                                ? (item.type.value || item.type.label || '')
                                : (item?.type || '');
                            worksheet.addRow({
                                index: index + 1,
                                staff_name: item?.staff?.name || item?.staff_name || '---',
                                shop_name: item?.shop?.name || item?.shop_name || @json(__('staff_expense.all_shops')),
                                type: typeVal,
                                amount: Number(item?.amount || 0),
                                expense_date: item?.expense_date ? moment(item.expense_date).format('YYYY-MM-DD') : '',
                                description: item?.description || '',
                                created_by: item?.created_by?.name || item?.creator_name || '---',
                                created_at: item?.created_at ? moment(item.created_at).format('YYYY-MM-DD HH:mm:ss') : '',
                            });
                        });

                        worksheet.getRow(1).font = { bold: true };
                        worksheet.getRow(1).fill = {
                            type: 'pattern',
                            pattern: 'solid',
                            fgColor: { argb: 'FFE2E8F0' }
                        };

                        const buffer = await workbook.xlsx.writeBuffer();
                        const blob = new Blob([buffer], {
                            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        });
                        const filename = 'Staff_Expense_Report_' + moment().format('YYYY_MM_DD_HHmmss') + '.xlsx';
                        saveAs(blob, filename);
                    },
                    verifyDialog(data, typeAction, btn) {
                        const confirmTemplate = `{{ __('global.dialog.confirm_action', ['action' => '__ACTION__']) }}`;
                        const confirmMsg = confirmTemplate.replace('__ACTION__', btn);
                        this.$store.confirmDialog.open({
                            data: {
                                message: confirmMsg,
                                btnClose: `{{ __('action_button.cancel') }}`,
                                btnSave: btn,
                                item: data,
                                urlName: `{{$routeName}}`,
                                typeAction: typeAction,
                                digPosition: "posTop",
                                class: "deleteDialog",
                                width: "18rem"
                            },
                            afterClosed: (result) => {
                                if (result) {
                                    let Url = `{{ url()->full() }}`;
                                    reloadData(Url);
                                }
                            }
                        });
                    },
                }));
            };

            if (window.Alpine) {
                registerXIndex();
            } else {
                document.addEventListener('alpine:init', registerXIndex);
            }
        })();
    </script>
@stop
