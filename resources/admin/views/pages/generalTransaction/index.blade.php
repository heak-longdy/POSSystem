@extends('admin::shared.layout')

@section('layout')
    @include('admin::shared.header', ['header_name' => __('general_transaction.title')])

    <style>
        .general-transaction-page .header {
            height: auto !important;
            min-height: 70px;
            z-index: 100 !important;
            overflow: visible !important;
        }
        .general-transaction-page .header-tab {
            height: auto !important;
            min-height: 54px;
            overflow: visible !important;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px 16px;
            padding: 8px 0;
        }
        .general-transaction-page .header-tab-wrapper {
            flex: 0 0 auto;
            max-width: 100%;
        }
        .general-transaction-page .header .header-action-button {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            width: auto;
            max-width: 100%;
        }
        .general-transaction-page .header .header-action-button > button,
        .general-transaction-page .header .header-action-button > a button {
            margin-left: 0 !important;
            height: 43px !important;
        }
        .general-transaction-page .header .header-action-button .filter {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .general-transaction-page .gt-filter-search,
        .general-transaction-page .gt-filter-date {
            order: 1;
        }
        .general-transaction-page .gt-filter-search input,
        .general-transaction-page .gt-filter-date .filter-input {
            height: 43px;
            box-sizing: border-box;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #ffffff;
            color: #334155;
            font-size: 12.5px;
            font-weight: 500;
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .general-transaction-page .gt-filter-search input::placeholder,
        .general-transaction-page .gt-filter-date .filter-input::placeholder {
            color: #94a3b8;
        }
        .general-transaction-page .gt-filter-search input {
            width: 210px;
            padding: 0 12px;
        }
        .general-transaction-page .gt-filter-date {
            width: 145px;
        }
        .general-transaction-page .gt-filter-date .filter-date-input {
            position: relative;
            width: 100%;
            cursor: pointer;
        }
        .general-transaction-page .gt-filter-date .filter-input {
            width: 100%;
            padding: 0 36px 0 12px;
            cursor: pointer;
        }
        .general-transaction-page .gt-filter-search input:focus,
        .general-transaction-page .gt-filter-date .filter-input:focus {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12) !important;
        }
        .general-transaction-page .gt-filter-date .bx-calendar {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            font-size: 18px;
            color: #64748b;
            pointer-events: none;
            line-height: 1;
        }
        .general-transaction-page .header .header-action-button .filter .btnSearch {
            order: 2;
            margin-left: 0 !important;
            height: 43px !important;
            width: 43px !important;
            min-width: 43px !important;
            padding: 0 !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 7px !important;
            background: #ffffff !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .general-transaction-page .header .header-action-button .filter .btnSearch:hover {
            background: #f8fafc !important;
            border-color: #2563eb !important;
        }
        .general-transaction-page .header .header-action-button .filter .btnSearch svg {
            color: #334155;
        }
        .general-transaction-page .btn-clear-filter {
            order: 3;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            border-radius: 7px;
            background: #fee2e2;
            color: #ef4444;
            border: 1px solid #fca5a5;
            text-decoration: none;
            transition: background-color 0.15s ease, color 0.15s ease;
            flex-shrink: 0;
        }
        .general-transaction-page .btn-clear-filter:hover {
            background: #fecaca;
            color: #b91c1c;
        }
        .general-transaction-page .gt-filter-error {
            order: 4;
            flex-basis: 100%;
            color: #dc2626;
            font-size: 11.5px;
            line-height: 1.4;
        }
        #ui-datepicker-div.general-transaction-datepicker {
            z-index: 9999 !important;
        }
        @media (max-width: 760px) {
            .general-transaction-page .header-action-button,
            .general-transaction-page .header-action-button .filter {
                width: 100%;
                align-items: stretch;
            }
            .general-transaction-page .gt-filter-search,
            .general-transaction-page .gt-filter-search input,
            .general-transaction-page .gt-filter-date {
                width: 100%;
            }
        }
    </style>

    @php
        $activeParams = array_merge(request()->except(['page', 'status']), ['status' => 1]);
        $disableParams = array_merge(request()->except(['page', 'status']), ['status' => 2]);
        $trashParams = array_merge(request()->except(['page', 'status']), ['status' => 'trash']);
    @endphp

    <div class="content-wrapper general-transaction-page" id="generalTransactionApp" x-data="xGeneralTransactionList">
        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        @component('admin::components.listingData', [
            'routeName' => $routeName,
            'createName' => __('general_transaction.button.create'),
            'createPermission' => 'general-transaction-create',
            'showCreate' => $status !== 'trash',
            'showSearch' => false,
            'showSearchButton' => true,
            'showTabs' => true,
            'filterStatus' => false,
            'filterView' => 'admin::pages.generalTransaction.filter',
            'filterData' => [
                'status' => $status,
                'routeName' => $routeName,
            ],
            'exportAction' => 'excel()',
            'exportLabel' => __('global.button.export'),
            'exportClass' => 'btn-excel-export',
            'data' => $data,
            'status' => $status,
            'emptyTitle' => __('general_transaction.list.empty'),
            'emptyMessage' => __('general_transaction.list.empty_action'),
            'tabs' => [
                [
                    'url' => route('admin-' . $routeName . '-list', $activeParams),
                    'label' => __('global.tab.active'),
                    'icon' => 'bx bx-data',
                    'active' => (string) $status === '1',
                ],
                [
                    'url' => route('admin-' . $routeName . '-list', $disableParams),
                    'label' => __('global.tab.disable'),
                    'icon' => 'bx bx-navigation',
                    'active' => (string) $status === '2',
                ],
                [
                    'url' => route('admin-' . $routeName . '-list', $trashParams),
                    'label' => __('global.tab.trash'),
                    'icon' => 'bx bx-trash-alt',
                    'active' => $status === 'trash',
                ],
            ],
            'tbHeader' => [
                ['field' => 'index', 'title' => __('global.table.no'), 'class' => '', 'colVal' => 5],
                ['field' => 'created_date', 'title' => __('general_transaction.table.created_at'), 'class' => '', 'colVal' => 18],
                ['field' => 'display_title', 'title' => __('general_transaction.table.title'), 'class' => 'text left', 'colVal' => 28],
                ['field' => 'items_count', 'title' => __('general_transaction.table.items'), 'class' => '', 'colVal' => 9],
                ['field' => 'display_items_total_amount', 'title' => __('general_transaction.table.total'), 'class' => 'text right', 'colVal' => 14],
                ['field' => 'display_creator_name', 'title' => __('general_transaction.table.created_by'), 'class' => 'text left', 'colVal' => 18],
                [
                    'field' => 'action',
                    'title' => '',
                    'class' => '',
                    'colVal' => 8,
                    'actions' => [
                        [
                            'key' => 'active',
                            'action' => [
                                [
                                    'url' => 'view',
                                    'title' => __('general_transaction.action.view'),
                                    'icon' => 'visibility',
                                    'type' => 'link',
                                ],
                                [
                                    'url' => 'edit',
                                    'title' => __('global.action.edit'),
                                    'icon' => 'edit',
                                    'type' => 'link',
                                ],
                                [
                                    'url' => 'delete',
                                    'title' => __('global.action.delete'),
                                    'icon' => 'delete',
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
                            'action' => [
                                [
                                    'url' => 'status',
                                    'title' => __('global.action.enable'),
                                    'icon' => 'refresh',
                                ],
                            ],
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
                                    'icon' => 'delete',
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
                    <label>{{ __('general_transaction.excel.exporting') }}</label>
                </div>
            </div>
        </template>
    </div>
@stop

@section('script')
    @include('admin::pages.report.partials.excel-assets')
    <script>
        (function() {
            const registerGeneralTransactionList = () => {
                Alpine.data('xGeneralTransactionList', () => ({
                    exportLoading: false,

                    @include('admin::pages.report.partials.excel-request')

                    init() {
                        this.$nextTick(() => this.initDatepickers());
                    },

                    initDatepickers() {
                        if (!window.jQuery || !$.fn.datepicker || !this.$refs.fromDate || !this.$refs.toDate) return;

                        const $from = $(this.$refs.fromDate);
                        const $to = $(this.$refs.toDate);
                        const readDate = ($input) => {
                            if (!$input.val()) return null;
                            try {
                                return $input.datepicker('getDate');
                            } catch (error) {
                                return null;
                            }
                        };
                        const options = {
                            dateFormat: 'yy-mm-dd',
                            changeYear: true,
                            changeMonth: true,
                            gotoCurrent: true,
                            yearRange: '-50:+10',
                            beforeShow: function(input, instance) {
                                instance.dpDiv.addClass('general-transaction-datepicker');
                            },
                            onClose: function(dateText, instance) {
                                instance.dpDiv.removeClass('general-transaction-datepicker');
                            },
                        };

                        if (!$from.hasClass('hasDatepicker')) {
                            $from.datepicker({
                                ...options,
                                onSelect: function(selected) {
                                    $to.datepicker('option', 'minDate', selected);
                                },
                            }).on('change', function() {
                                $to.datepicker('option', 'minDate', readDate($from));
                            });
                        }

                        if (!$to.hasClass('hasDatepicker')) {
                            $to.datepicker({
                                ...options,
                                onSelect: function(selected) {
                                    $from.datepicker('option', 'maxDate', selected);
                                },
                            }).on('change', function() {
                                $from.datepicker('option', 'maxDate', readDate($to));
                            });
                        }

                        $to.datepicker('option', 'minDate', readDate($from));
                        $from.datepicker('option', 'maxDate', readDate($to));
                    },

                    getExportParams() {
                        const params = new URLSearchParams(window.location.search);

                        if (window.MDI && Array.isArray(window.MDI.tabs) && window.MDI.activeTabKey) {
                            const activeTab = window.MDI.tabs.find((tab) => tab.key === window.MDI.activeTabKey);
                            if (activeTab && activeTab.url && activeTab.url.includes('?')) {
                                const tabParams = new URLSearchParams(activeTab.url.split('?').slice(1).join('?'));
                                for (const [key, value] of tabParams.entries()) {
                                    if (value !== '' && !params.has(key)) params.set(key, value);
                                }
                            }
                        }

                        const initialQuery = @json(request()->query());
                        Object.entries(initialQuery || {}).forEach(([key, value]) => {
                            if (value !== null && value !== undefined && value !== '' && !params.has(key)) {
                                params.set(key, value);
                            }
                        });

                        const form = this.$root ? this.$root.querySelector('form.filter') : null;
                        if (form) {
                            new FormData(form).forEach((value, key) => {
                                const current = typeof value === 'string' ? value.trim() : value;
                                if (current !== '') params.set(key, current);
                                else params.delete(key);
                            });
                        }

                        [['from_date', this.$refs.fromDate], ['to_date', this.$refs.toDate]].forEach(([key, input]) => {
                            if (!input) return;
                            const value = input.value.trim();
                            if (value) params.set(key, value);
                            else params.delete(key);
                        });

                        params.set('status', String(@json($status)));
                        params.delete('page');
                        return params;
                    },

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
                        const worksheet = workbook.addWorksheet(@json(__('general_transaction.excel.sheet_name')));
                        const rows = Array.isArray(reportData) ? reportData : (reportData?.rows || []);

                        worksheet.columns = [
                            { header: @json(__('global.table.no')), key: 'index', width: 8 },
                            { header: @json(__('general_transaction.table.created_at')), key: 'created_at', width: 22 },
                            { header: @json(__('general_transaction.table.title')), key: 'title', width: 28 },
                            { header: @json(__('general_transaction.table.total')), key: 'total_amount', width: 16 },
                            { header: @json(__('general_transaction.table.remark')), key: 'remark', width: 36 },
                            { header: @json(__('general_transaction.table.item_amount')), key: 'item_amount', width: 16 },
                            { header: @json(__('general_transaction.table.created_by')), key: 'creator_name', width: 20 },
                        ];
                        worksheet.getColumn('total_amount').numFmt = '#,##0.00';
                        worksheet.getColumn('item_amount').numFmt = '#,##0.00';

                        rows.forEach((row, index) => {
                            worksheet.addRow({
                                index: index + 1,
                                created_at: row?.created_at || '',
                                title: row?.title || '',
                                total_amount: Number(row?.total_amount || 0),
                                remark: row?.remark || '',
                                item_amount: Number(row?.item_amount || 0),
                                creator_name: row?.creator_name || '---',
                            });
                        });

                        worksheet.getRow(1).font = { bold: true };
                        worksheet.getRow(1).fill = {
                            type: 'pattern',
                            pattern: 'solid',
                            fgColor: { argb: 'FFE2E8F0' },
                        };

                        const buffer = await workbook.xlsx.writeBuffer();
                        const blob = new Blob([buffer], {
                            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        });
                        const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 12);
                        saveAs(blob, 'General_Transactions_' + stamp + '.xlsx');
                    },

                    verifyDialog(data, typeAction, btn) {
                        const confirmTemplate = @json(__('global.dialog.confirm_action', ['action' => '__ACTION__']));
                        const confirmMsg = confirmTemplate.replace('__ACTION__', btn);
                        this.$store.confirmDialog.open({
                            data: {
                                message: confirmMsg,
                                btnClose: @json(__('action_button.cancel')),
                                btnSave: btn,
                                item: data,
                                urlName: @json($routeName),
                                typeAction: typeAction,
                                digPosition: 'posTop',
                                class: 'deleteDialog',
                                width: '18rem',
                            },
                            afterClosed: (result) => {
                                if (result) reloadData(@json(url()->full()));
                            },
                        });
                    },
                }));
            };

            if (window.Alpine) registerGeneralTransactionList();
            else document.addEventListener('alpine:init', registerGeneralTransactionList);
        })();
    </script>
@stop
