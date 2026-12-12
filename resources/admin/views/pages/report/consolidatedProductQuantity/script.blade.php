<script>
    (() => {
        const register = () => Alpine.data('xConsolidatedProductQuantityReport', () => ({
            exportLoading: false,
            filterValues: {},
            showDetailsModal: false,
            detailsLoading: false,
            detailsData: null,
            detailsProductId: null,
            showPaymentModal: false,
            submittingPayment: false,
            paymentError: '',
            paymentModal: {
                product_id: null,
                product_code: '',
                product_name: '',
                from_date: '',
                to_date: '',
                shop_id: '',
                has_search: false,
                total_income_amount: 0,
                total_paid_amount: 0,
                outstanding_balance: 0,
                payment_status: 'unpaid',
            },
            paymentForm: {
                supplier_id: '',
                amount: '',
                payment_date: '',
                payment_method: 'Cash',
                reference_no: '',
                note: '',
                payment_request_key: '',
            },
            showHistoryModal: false,
            historyLoading: false,
            historyData: null,
            historyTarget: null,
            deletingPaymentId: null,
            init() {
                this.$nextTick(() => {
                    this.initDatepickers();
                    if (!window.jQuery || !$.fn.select2) return;
                    $(this.$refs.filterForm).find('select.select2').each((index, element) => {
                        const $select = $(element);
                        this.filterValues[element.name] = $select.val() || '';
                        if (!$select.data('select2')) {
                            $select.select2({ placeholder: $select.find('option[value=""]').text(), width: '100%' });
                        }
                        $select.off('.consolidatedQuantity')
                            .on('select2:open.consolidatedQuantity', () => {
                                if (typeof window.$select2FocusInputSearch === 'function') window.$select2FocusInputSearch();
                            }).on('change.consolidatedQuantity select2:select.consolidatedQuantity select2:clear.consolidatedQuantity select2:unselect.consolidatedQuantity', () => {
                                this.filterValues[element.name] = $select.val() || '';
                            });
                    });
                });
            },
            initDatepickers() {
                if (!window.jQuery || !$.fn.datepicker || !this.$refs.fromDate || !this.$refs.toDate) return;
                const $from = $(this.$refs.fromDate), $to = $(this.$refs.toDate);
                const options = {
                    dateFormat: 'yy-mm-dd', changeYear: true, changeMonth: true, gotoCurrent: true, yearRange: '-50:+10',
                    beforeShow(input, instance) { instance.dpDiv.addClass('consolidated-product-datepicker'); },
                    onClose(date, instance) { instance.dpDiv.removeClass('consolidated-product-datepicker'); },
                };
                const syncFrom = () => $to.datepicker('option', 'minDate', $from.val() ? $from.datepicker('getDate') : null);
                const syncTo = () => $from.datepicker('option', 'maxDate', $to.val() ? $to.datepicker('getDate') : null);
                if (!$from.hasClass('hasDatepicker')) $from.datepicker({ ...options, onSelect: syncFrom });
                if (!$to.hasClass('hasDatepicker')) $to.datepicker({ ...options, onSelect: syncTo });
                $from.off('change.consolidatedQuantity').on('change.consolidatedQuantity', syncFrom);
                $to.off('change.consolidatedQuantity').on('change.consolidatedQuantity', syncTo);
                syncFrom(); syncTo();
            },
            destroy() {
                this.closeDetailsModal();
                this.closePaymentModal();
                this.closeHistoryModal();
                if (!window.jQuery) return;
                $(this.$refs.filterForm).find('select.select2').each((index, element) => {
                    const $select = $(element).off('.consolidatedQuantity');
                    if ($select.data('select2')) $select.select2('destroy');
                });
                [this.$refs.fromDate, this.$refs.toDate].forEach(element => {
                    if (element && $(element).hasClass('hasDatepicker')) {
                        const $input = $(element);
                        if ($.datepicker._curInst?.input?.[0] === element) {
                            $input.datepicker('hide');
                            $.datepicker.dpDiv.stop(true, true).hide();
                        }
                        $input.off('.consolidatedQuantity').datepicker('destroy');
                    }
                });
            },
            resetFilter(name) {
                $(this.$refs.filterForm).find(`select[name="${name}"]`).val('').trigger('change');
            },
            async openDetailsModal(productId = null, page = 1) {
                this.showDetailsModal = true;
                this.detailsLoading = true;
                this.detailsProductId = productId !== null ? productId : this.detailsProductId;
                this.detailsData = null;
                try {
                    const params = this.getExportParams();
                    if (this.detailsProductId) {
                        params.set('product_id', this.detailsProductId);
                    }
                    if (page > 1) {
                        params.set('page', page);
                    }
                    const url = `{{ route('admin-' . $routeName . '-details') }}?` + params.toString();
                    const response = await fetch(url, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    if (!response.ok) throw new Error('Failed to load details');
                    this.detailsData = await response.json();
                } catch (error) {
                    console.error(error);
                } finally {
                    this.detailsLoading = false;
                }
            },
            closeDetailsModal() {
                this.showDetailsModal = false;
                this.detailsData = null;
                this.detailsProductId = null;
            },
            fetchDetails(productId = null, page = 1) {
                this.openDetailsModal(productId !== null ? productId : this.detailsProductId, page);
            },
            generateRequestKey() {
                if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                    return window.crypto.randomUUID();
                }
                return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                    const r = Math.random() * 16 | 0;
                    const v = c === 'x' ? r : (r & 0x3 | 0x8);
                    return v.toString(16);
                });
            },
            openPaymentModal(row) {
                const params = this.getExportParams();
                this.paymentError = '';
                this.submittingPayment = false;
                this.paymentModal = {
                    product_id: row.product_id,
                    product_code: row.product_code || '—',
                    product_name: row.product_name || '',
                    from_date: params.get('from_date') || @json($filters['from_date'] ?? date('Y-m-d')),
                    to_date: params.get('to_date') || @json($filters['to_date'] ?? date('Y-m-d')),
                    shop_id: params.get('shop_id') || '',
                    has_search: Boolean((params.get('search') || '').trim()),
                    total_income_amount: Number(row.total_income_amount || 0),
                    total_paid_amount: Number(row.total_paid_amount || 0),
                    outstanding_balance: Number(row.outstanding_balance || 0),
                    overlapping_settlement: row.overlapping_settlement || null,
                    payment_status: row.payment_status || 'unpaid',
                };
                const todayStr = window.moment ? moment().locale('en').format('YYYY-MM-DD') : new Date().toISOString().slice(0, 10);
                this.paymentForm = {
                    supplier_id: '',
                    amount: this.paymentModal.outstanding_balance > 0 ? this.paymentModal.outstanding_balance.toFixed(2) : '',
                    payment_date: todayStr,
                    payment_method: 'Cash',
                    reference_no: '',
                    note: '',
                    payment_request_key: this.generateRequestKey(),
                };
                this.showPaymentModal = true;
                this.$nextTick(() => {
                    this.initPaymentModalControls();
                });
            },
            bindModalSelect2Position($select) {
                const instance = $select.data('select2');
                const dropdown = instance?.dropdown;
                if (!dropdown || dropdown._cpqOffsetPatched) return;
                const positionDropdown = dropdown._positionDropdown;
                // Bundled Select2 4.0.0 sets page offsets even with dropdownParent inside a fixed modal.
                dropdown._positionDropdown = function () {
                    positionDropdown.call(this);
                    const parent = this.$dropdownParent;
                    const offset = parent?.offset();
                    if (!offset) return;
                    this.$dropdownContainer.css({
                        top: parseFloat(this.$dropdownContainer.css('top')) - offset.top + parent.scrollTop(),
                        left: parseFloat(this.$dropdownContainer.css('left')) - offset.left + parent.scrollLeft(),
                    });
                };
                dropdown._cpqOffsetPatched = true;
            },
            initPaymentModalControls() {
                if (!window.jQuery) return;
                const modalParent = this.$refs.paymentModalBackdrop
                    ? $(this.$refs.paymentModalBackdrop)
                    : (this.$refs.paymentModalCard ? $(this.$refs.paymentModalCard) : undefined);
                if ($.fn.select2 && this.$refs.paymentSupplierSelect) {
                    const $sup = $(this.$refs.paymentSupplierSelect);
                    if ($sup.data('select2')) $sup.select2('destroy');
                    $sup.val('').select2({
                        placeholder: @js(__('consolidated_product_quantity.payment.select_supplier')),
                        width: '100%',
                        dropdownParent: modalParent,
                    }).off('.cpqPayment').on('select2:open.cpqPayment', () => {
                        if (typeof window.$select2FocusInputSearch === 'function') window.$select2FocusInputSearch();
                    }).on('change.cpqPayment select2:select.cpqPayment select2:clear.cpqPayment select2:unselect.cpqPayment', () => {
                        this.paymentForm.supplier_id = $sup.val() || '';
                    });
                    this.bindModalSelect2Position($sup);
                }
                if ($.fn.select2 && this.$refs.paymentMethodSelect) {
                    const $method = $(this.$refs.paymentMethodSelect);
                    if ($method.data('select2')) $method.select2('destroy');
                    $method.val(this.paymentForm.payment_method || 'Cash').select2({
                        width: '100%',
                        dropdownParent: modalParent,
                    }).off('.cpqPayment').on('select2:open.cpqPayment', () => {
                        if (typeof window.$select2FocusInputSearch === 'function') window.$select2FocusInputSearch();
                    }).on('change.cpqPayment select2:select.cpqPayment', () => {
                        this.paymentForm.payment_method = $method.val() || 'Cash';
                    });
                    this.bindModalSelect2Position($method);
                }
                if ($.fn.datepicker && this.$refs.paymentDateInput) {
                    const $date = $(this.$refs.paymentDateInput);
                    if ($date.hasClass('hasDatepicker')) $date.datepicker('destroy');
                    $date.datepicker({
                        dateFormat: 'yy-mm-dd',
                        changeYear: true,
                        changeMonth: true,
                        gotoCurrent: true,
                        yearRange: '-50:+10',
                        beforeShow(input, instance) { instance.dpDiv.addClass('consolidated-product-payment-datepicker'); },
                        onClose(dateText, instance) { instance.dpDiv.removeClass('consolidated-product-payment-datepicker'); },
                        onSelect: (dateText) => {
                            this.paymentForm.payment_date = dateText;
                        },
                    }).off('.cpqPayment').on('change.cpqPayment', (e) => {
                        this.paymentForm.payment_date = e.target.value;
                    });
                    $date.datepicker('setDate', this.paymentForm.payment_date);
                }
            },
            resetPaymentSupplier() {
                if (window.jQuery && this.$refs.paymentSupplierSelect) {
                    $(this.$refs.paymentSupplierSelect).val('').trigger('change');
                }
                this.paymentForm.supplier_id = '';
            },
            closePaymentModal() {
                if (window.jQuery) {
                    if (this.$refs.paymentSupplierSelect) {
                        const $sup = $(this.$refs.paymentSupplierSelect).off('.cpqPayment');
                        if ($sup.data('select2')) $sup.select2('destroy');
                    }
                    if (this.$refs.paymentMethodSelect) {
                        const $method = $(this.$refs.paymentMethodSelect).off('.cpqPayment');
                        if ($method.data('select2')) $method.select2('destroy');
                    }
                    if (this.$refs.paymentDateInput && $(this.$refs.paymentDateInput).hasClass('hasDatepicker')) {
                        const $date = $(this.$refs.paymentDateInput);
                        $date.datepicker('hide');
                        $date.off('.cpqPayment').datepicker('destroy');
                    }
                }
                this.showPaymentModal = false;
                this.paymentError = '';
            },
            async submitPayment() {
                if (this.submittingPayment) return;
                this.paymentError = '';
                if (!this.paymentForm.supplier_id) {
                    this.paymentError = @js(__('consolidated_product_quantity.payment.supplier_required'));
                    return;
                }
                const outstanding = Number(this.paymentModal.outstanding_balance || 0);
                const amountValue = Number(this.paymentForm.amount || 0);
                const amountCents = Math.round(amountValue * 100);
                const outstandingCents = Math.round(outstanding * 100);
                if (!amountValue || amountCents <= 0) {
                    this.paymentError = @js(__('consolidated_product_quantity.payment.amount_min'));
                    return;
                }
                if (amountCents > outstandingCents) {
                    this.paymentError = @js(__('consolidated_product_quantity.payment.amount_exceeds_balance', ['balance' => '__BAL__'])).replace('__BAL__', outstanding.toFixed(2));
                    return;
                }
                if (!this.paymentForm.payment_date) {
                    this.paymentError = @js(__('consolidated_product_quantity.payment.date_required'));
                    return;
                }
                const paymentMode = amountCents >= outstandingCents ? 'full' : 'partial';
                this.submittingPayment = true;
                try {
                    const formData = new FormData();
                    formData.append('_token', '{{ csrf_token() }}');
                    formData.append('product_id', this.paymentModal.product_id);
                    formData.append('supplier_id', this.paymentForm.supplier_id);
                    if (this.paymentModal.shop_id) formData.append('shop_id', this.paymentModal.shop_id);
                    formData.append('from_date', this.paymentModal.from_date);
                    formData.append('to_date', this.paymentModal.to_date);
                    formData.append('payment_mode', paymentMode);
                    formData.append('amount', amountValue.toFixed(2));
                    formData.append('payment_date', this.paymentForm.payment_date);
                    formData.append('payment_method', this.paymentForm.payment_method || 'Cash');
                    if (this.paymentForm.reference_no) formData.append('reference_no', this.paymentForm.reference_no);
                    if (this.paymentForm.note) formData.append('note', this.paymentForm.note);
                    if (this.paymentForm.payment_request_key) formData.append('payment_request_key', this.paymentForm.payment_request_key);
                    if (this.$refs.paymentReceiptInput?.files?.[0]) {
                        formData.append('receipt', this.$refs.paymentReceiptInput.files[0]);
                    }
                    const response = await fetch(@js(route('admin-' . $routeName . '-store-payment')), {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: formData,
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok || data.status !== 'success') {
                        const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                        this.paymentError = firstError || data.message || @js(__('consolidated_product_quantity.payment.failed'));
                        return;
                    }
                    this.closePaymentModal();
                    if (typeof window.reloadData === 'function') {
                        window.reloadData(window.location.href);
                    } else {
                        window.location.reload();
                    }
                } catch (err) {
                    console.error(err);
                    this.paymentError = @js(__('consolidated_product_quantity.payment.failed'));
                } finally {
                    this.submittingPayment = false;
                }
            },
            async openHistoryModal(row, scopeOverride = null) {
                const params = this.getExportParams();
                const historyScope = scopeOverride || row.history_scope || null;
                this.historyTarget = { ...row, history_scope: historyScope };
                this.showHistoryModal = true;
                this.historyLoading = true;
                this.historyData = null;
                try {
                    const query = new URLSearchParams({
                        product_id: row.product_id,
                        from_date: historyScope?.from_date || params.get('from_date') || @json($filters['from_date'] ?? date('Y-m-d')),
                        to_date: historyScope?.to_date || params.get('to_date') || @json($filters['to_date'] ?? date('Y-m-d')),
                    });
                    if (historyScope) {
                        if (historyScope.shop_id) query.set('shop_id', historyScope.shop_id);
                    } else if (params.get('shop_id')) {
                        query.set('shop_id', params.get('shop_id'));
                    }
                    const response = await fetch(@js(route('admin-' . $routeName . '-payment-history')) + '?' + query.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    if (!response.ok) throw new Error('Failed to load payment history');
                    this.historyData = await response.json();
                } catch (err) {
                    console.error(err);
                } finally {
                    this.historyLoading = false;
                }
            },
            closeHistoryModal() {
                this.showHistoryModal = false;
                this.historyData = null;
                this.historyTarget = null;
                this.deletingPaymentId = null;
            },
            async voidPayment(item) {
                const confirmMsg = @js(__('consolidated_product_quantity.payment.confirm_void', ['number' => '__NUM__', 'amount' => '__AMT__']))
                    .replace('__NUM__', item.payment_number)
                    .replace('__AMT__', Number(item.amount || 0).toFixed(2));
                if (!window.confirm(confirmMsg)) return;
                this.deletingPaymentId = item.id;
                try {
                    const url = @js(url('admin/report/consolidated-product-quantity/payments')) + '/' + item.id;
                    const response = await fetch(url, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok || data.status !== 'success') {
                        window.alert(data.message || @js(__('consolidated_product_quantity.payment.failed')));
                        return;
                    }
                    if (this.historyTarget) {
                        await this.openHistoryModal(this.historyTarget);
                    }
                    if (typeof window.reloadData === 'function') {
                        window.reloadData(window.location.href);
                    } else {
                        window.location.reload();
                    }
                } catch (err) {
                    console.error(err);
                    window.alert(@js(__('consolidated_product_quantity.payment.failed')));
                } finally {
                    this.deletingPaymentId = null;
                }
            },
            @include('admin::pages.report.partials.excel-request')
            getExportParams() {
                const params = new URLSearchParams(window.location.search);
                if (window.MDI && Array.isArray(window.MDI.tabs)) {
                    const tab = window.MDI.tabs.find(tab => tab.key === window.MDI.activeTabKey);
                    if (tab?.url) {
                        new URL(tab.url, window.location.href).searchParams.forEach((value, key) => params.set(key, value));
                    }
                }
                const initialQuery = @json(request()->query());
                Object.entries(initialQuery).forEach(([key, value]) => {
                    if (value !== null && !params.has(key)) params.set(key, value);
                });
                const setValue = (key, value) => {
                    const text = String(value ?? '').trim();
                    if (text) params.set(key, text); else params.delete(key);
                };
                if (this.$refs.filterForm) {
                    for (const [key, value] of new FormData(this.$refs.filterForm)) setValue(key, value);
                }
                Object.entries(this.filterValues).forEach(([key, value]) => setValue(key, value));
                if (this.$refs.fromDate) setValue('from_date', this.$refs.fromDate.value);
                if (this.$refs.toDate) setValue('to_date', this.$refs.toDate.value);
                params.delete('page');
                const allowed = ['from_date', 'to_date', 'shop_id', 'category_id', 'product_id', 'payment_status', 'search'];
                for (const key of [...params.keys()]) if (!allowed.includes(key)) params.delete(key);
                return params;
            },
            async excel() {
                if (this.exportLoading) return;
                this.exportLoading = true;
                try {
                    const data = await this.requestReportExport(this.getExportParams());
                    await this.runExcelExport(data);
                } catch (error) {
                    this.showReportExportError(error);
                } finally {
                    this.exportLoading = false;
                }
            },
            async exportExcel() { return this.excel(); },
            async runExcelExport(reportData) {
                const workbook = new ExcelJS.Workbook();
                const worksheet = workbook.addWorksheet(@json(__('consolidated_product_quantity.sheet_name')));
                const statusLabels = {
                    unpaid: @json(__('consolidated_product_quantity.status_unpaid')),
                    partial: @json(__('consolidated_product_quantity.status_partial')),
                    paid: @json(__('consolidated_product_quantity.status_paid')),
                };
                worksheet.columns = [
                    { header: @json(__('global.table.no')), key: 'index', width: 8 },
                    { header: @json(__('consolidated_product_quantity.product_code')), key: 'product_code', width: 20 },
                    { header: @json(__('consolidated_product_quantity.product_name')), key: 'product_name', width: 36 },
                    { header: @json(__('consolidated_product_quantity.category_name')), key: 'category_name', width: 24 },
                    { header: @json(__('consolidated_product_quantity.uom_name')), key: 'uom_name', width: 16 },
                    { header: @json(__('consolidated_product_quantity.order_count')), key: 'order_count', width: 16 },
                    { header: @json(__('consolidated_product_quantity.total_quantity')), key: 'total_quantity', width: 20 },
                    { header: @json(__('consolidated_product_quantity.total_amount')), key: 'total_amount', width: 20 },
                    { header: @json(__('consolidated_product_quantity.total_income_amount')), key: 'total_income_amount', width: 22 },
                    { header: @json(__('consolidated_product_quantity.total_paid_amount')), key: 'total_paid_amount', width: 20 },
                    { header: @json(__('consolidated_product_quantity.outstanding_balance')), key: 'outstanding_balance', width: 22 },
                    { header: @json(__('consolidated_product_quantity.payment_status_label')), key: 'payment_status', width: 18 },
                ];
                reportData.rows.forEach((row, index) => worksheet.addRow({
                    index: index + 1,
                    product_code: row.product_code || '—',
                    product_name: row.product_name || @json(__('consolidated_product_quantity.unknown_product')).replace(':id', row.product_id),
                    category_name: row.category_name || '—', uom_name: row.uom_name || '—',
                    order_count: Number(row.order_count), total_quantity: Number(row.total_quantity),
                    total_amount: Number(row.total_amount),
                    total_income_amount: Number(row.total_income_amount || 0),
                    total_paid_amount: Number(row.total_paid_amount || 0),
                    outstanding_balance: Number(row.outstanding_balance || 0),
                    payment_status: statusLabels[row.payment_status] || statusLabels.unpaid,
                }));
                const total = worksheet.addRow({
                    product_code: @json(__('consolidated_product_quantity.total')),
                    order_count: Number(reportData.summary.order_count), total_quantity: Number(reportData.summary.total_quantity),
                    total_amount: Number(reportData.summary.total_amount),
                    total_income_amount: Number(reportData.summary.total_income_amount || 0),
                    total_paid_amount: Number(reportData.summary.total_paid_amount || 0),
                    outstanding_balance: Number(reportData.summary.outstanding_balance || 0),
                });
                total.font = { bold: true };
                for (const key of ['order_count', 'total_quantity']) {
                    worksheet.getColumn(key).numFmt = '#,##0';
                    worksheet.getColumn(key).alignment = { horizontal: 'right' };
                }
                worksheet.getRow(1).font = { bold: true };
                for (const key of ['total_amount', 'total_income_amount', 'total_paid_amount', 'outstanding_balance']) {
                    worksheet.getColumn(key).numFmt = '$#,##0.00';
                    worksheet.getColumn(key).alignment = { horizontal: 'right' };
                }
                worksheet.getRow(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFE2E8F0' } };
                worksheet.views = [{ state: 'frozen', ySplit: 1 }];
                const buffer = await workbook.xlsx.writeBuffer();
                saveAs(new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
                    'Consolidated_Product_Quantity_' + moment().format('YYYY_MM_DD_HHmmss') + '.xlsx');
            },
        }));
        if (window.Alpine) register(); else document.addEventListener('alpine:init', register, { once: true });
    })();
</script>
