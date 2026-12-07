<script>
    (() => {
        const register = () => Alpine.data('xStockOnHandReport', () => ({
            grouping: @json($grouping),
            exportLoading: false,
            filterValues: {},

            init() {
                this.$nextTick(() => {
                    if (!window.jQuery || !$.fn.select2 || !this.$refs.filterForm) return;
                    $(this.$refs.filterForm).find('select.select2').each((index, element) => {
                        const $select = $(element);
                        this.filterValues[element.name] = $select.val() || '';
                        if (!$select.data('select2')) {
                            $select.select2({
                                placeholder: $select.find('option[value=""]').text(),
                                width: '100%',
                            });
                        }
                        $select.off('.stockOnHandReport')
                            .on('select2:open.stockOnHandReport', () => {
                                if (typeof window.$select2FocusInputSearch === 'function') {
                                    window.$select2FocusInputSearch();
                                }
                            })
                            .on('change.stockOnHandReport select2:select.stockOnHandReport select2:clear.stockOnHandReport select2:unselect.stockOnHandReport', () => {
                                this.filterValues[element.name] = $select.val() || '';
                            });
                    });
                });
            },

            destroy() {
                if (!window.jQuery || !this.$refs.filterForm) return;
                $(this.$refs.filterForm).find('select.select2').each((index, element) => {
                    const $select = $(element).off('.stockOnHandReport');
                    if ($select.data('select2')) {
                        $select.select2('destroy');
                    }
                });
            },

            resetFilter(name) {
                if (!window.jQuery || !this.$refs.filterForm) return;
                $(this.$refs.filterForm).find(`select[name="${name}"]`).val('').trigger('change');
            },

            @include('admin::pages.report.partials.excel-request')

            getExportParams() {
                // 1. Start with top-level browser query (for direct navigation and automated tests)
                const params = new URLSearchParams(window.location.search);

                // 2. Capture active MDI workspace tab query if running inside the MDI tab manager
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

                // 3. Merge server-rendered initial query parameters
                const initialQuery = @json($filters ?? []);
                if (initialQuery && typeof initialQuery === 'object') {
                    for (const [key, value] of Object.entries(initialQuery)) {
                        if (value !== null && value !== undefined && value !== '' && !params.has(key)) {
                            params.set(key, String(value));
                        }
                    }
                }

                // 4. Capture current values from the tab's active filter form DOM controls
                const form = (this.$root ? this.$root.querySelector('#stockOnHandFilterForm') : null)
                    || document.getElementById('stockOnHandFilterForm');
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

                // 5. Sync Select2 filter values tracked in Alpine component state
                if (this.filterValues && typeof this.filterValues === 'object') {
                    for (const [key, value] of Object.entries(this.filterValues)) {
                        const trimmed = typeof value === 'string' ? value.trim() : value;
                        if (trimmed) {
                            params.set(key, trimmed);
                        } else if (value === '' && params.has(key)) {
                            params.delete(key);
                        }
                    }
                }

                // 6. Ensure grouping reflects active component state
                params.set('grouping', this.grouping);

                // 7. CRITICAL: Remove pagination parameter so export retrieves the complete matching dataset
                params.delete('page');

                const allowed = ['grouping', 'shop_id', 'category_id', 'product_id', 'stock_status', 'search'];
                for (const key of [...params.keys()]) {
                    if (!allowed.includes(key)) {
                        params.delete(key);
                    }
                }

                return params;
            },

            async excel() {
                if (this.exportLoading) return;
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
                const sheetName = @json(__('stock_on_hand_report.excel.sheet_name'));
                const worksheet = workbook.addWorksheet(sheetName);
                const grouping = reportData.grouping || this.grouping;
                const rows = Array.isArray(reportData) ? reportData : (reportData?.rows || []);
                const summary = reportData?.summary || {};

                if (grouping === 'by_product') {
                    worksheet.columns = [
                        { header: @json(__('stock_on_hand_report.table.no')), key: 'index', width: 8 },
                        { header: @json(__('stock_on_hand_report.table.product_code')), key: 'product_code', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.product')), key: 'product_name', width: 32 },
                        { header: @json(__('stock_on_hand_report.table.category')), key: 'category_name', width: 20 },
                        { header: @json(__('stock_on_hand_report.table.uom')), key: 'uom_name', width: 14 },
                        { header: @json(__('stock_on_hand_report.table.shop_count')), key: 'shop_count', width: 12 },
                        { header: @json(__('stock_on_hand_report.table.current_stock')), key: 'current_stock', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.unit_cost')), key: 'unit_cost', width: 14 },
                        { header: @json(__('stock_on_hand_report.table.total_cost')), key: 'total_cost', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.unit_price')), key: 'unit_price', width: 14 },
                        { header: @json(__('stock_on_hand_report.table.total_amount')), key: 'total_amount', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.estimated_margin')), key: 'estimated_margin', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.stock_status')), key: 'stock_status_label', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.updated_at')), key: 'updated_at_formatted', width: 22 },
                    ];
                } else {
                    worksheet.columns = [
                        { header: @json(__('stock_on_hand_report.table.no')), key: 'index', width: 8 },
                        { header: @json(__('stock_on_hand_report.table.shop')), key: 'shop_name', width: 22 },
                        { header: @json(__('stock_on_hand_report.table.product_code')), key: 'product_code', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.product')), key: 'product_name', width: 32 },
                        { header: @json(__('stock_on_hand_report.table.category')), key: 'category_name', width: 20 },
                        { header: @json(__('stock_on_hand_report.table.uom')), key: 'uom_name', width: 14 },
                        { header: @json(__('stock_on_hand_report.table.current_stock')), key: 'current_stock', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.unit_cost')), key: 'unit_cost', width: 14 },
                        { header: @json(__('stock_on_hand_report.table.total_cost')), key: 'total_cost', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.unit_price')), key: 'unit_price', width: 14 },
                        { header: @json(__('stock_on_hand_report.table.total_amount')), key: 'total_amount', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.estimated_margin')), key: 'estimated_margin', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.stock_status')), key: 'stock_status_label', width: 16 },
                        { header: @json(__('stock_on_hand_report.table.updated_at')), key: 'updated_at_formatted', width: 22 },
                    ];
                }

                rows.forEach((row, idx) => {
                    worksheet.addRow({
                        index: idx + 1,
                        shop_name: row.shop_name || '—',
                        product_code: row.product_code || '—',
                        product_name: row.product_name || '—',
                        category_name: row.category_name || '—',
                        uom_name: row.uom_name || '—',
                        shop_count: Number(row.shop_count || 0),
                        current_stock: Number(row.current_stock || 0),
                        unit_cost: Number(row.unit_cost || 0),
                        total_cost: Number(row.total_cost || 0),
                        unit_price: Number(row.unit_price || 0),
                        total_amount: Number(row.total_amount || 0),
                        estimated_margin: Number(row.estimated_margin || 0),
                        stock_status_label: row.stock_status_label || '',
                        updated_at_formatted: row.updated_at_formatted || '—',
                    });
                });

                const totalRow = worksheet.addRow({
                    product_code: @json(__('stock_on_hand_report.table.total')),
                    current_stock: Number(summary.total_stock || 0),
                    total_cost: Number(summary.total_cost || 0),
                    total_amount: Number(summary.total_amount || 0),
                    estimated_margin: Number(summary.estimated_margin || 0),
                });
                totalRow.font = { bold: true };

                worksheet.getColumn('current_stock').numFmt = '#,##0.##';
                worksheet.getColumn('current_stock').alignment = { horizontal: 'right' };
                if (grouping === 'by_product') {
                    worksheet.getColumn('shop_count').numFmt = '#,##0';
                    worksheet.getColumn('shop_count').alignment = { horizontal: 'center' };
                }
                for (const key of ['unit_cost', 'total_cost', 'unit_price', 'total_amount', 'estimated_margin']) {
                    worksheet.getColumn(key).numFmt = '$#,##0.00';
                    worksheet.getColumn(key).alignment = { horizontal: 'right' };
                }

                worksheet.getRow(1).font = { bold: true };
                worksheet.getRow(1).fill = {
                    type: 'pattern',
                    pattern: 'solid',
                    fgColor: { argb: 'FFE2E8F0' },
                };
                worksheet.views = [{ state: 'frozen', ySplit: 1 }];

                const buffer = await workbook.xlsx.writeBuffer();
                const blob = new Blob([buffer], {
                    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                });
                const filename = @json(__('stock_on_hand_report.excel.file_prefix')) + moment().format('YYYY_MM_DD_HHmmss') + '.xlsx';
                saveAs(blob, filename);
            },
        }));

        if (window.Alpine) {
            register();
        } else {
            document.addEventListener('alpine:init', register, { once: true });
        }
    })();
</script>
