@extends('admin::shared.layout')

@section('layout')
    @include('admin::shared.header', ['header_name' => '', 'customClass' => 'headerInForm'])
    @php
        $readonly = $readonly ?? false;
        $returnStatus = match ((string) ($status ?? 1)) {
            'trash' => 'trash',
            '2' => 2,
            default => 1,
        };
        $formItems = old('items');
        if (!is_array($formItems)) {
            $formItems = $data
                ? $data->items->map(fn ($item) => ['remark' => $item->remark ?? '', 'amount' => $item->amount])->all()
                : [];
        }
        $formItems = array_values($formItems);
        if (!$formItems) $formItems = [['remark' => '', 'amount' => '0.00']];
        $formItems = array_map(function ($item, $index) {
            $item = is_array($item) ? $item : [];
            $remark = $item['remark'] ?? '';
            $amount = $item['amount'] ?? '0.00';

            return [
                'key' => 'row-' . $index,
                'remark' => is_scalar($remark) ? (string) $remark : '',
                'amount' => is_scalar($amount) ? (string) $amount : '0.00',
            ];
        }, $formItems, array_keys($formItems));
        $formTitle = old('title', $data?->title ?? '');
        if (!is_scalar($formTitle)) $formTitle = $data?->title ?? '';
        $formStatus = old('status', $data?->status ?? 1);
        if (!is_scalar($formStatus)) $formStatus = $data?->status ?? 1;
    @endphp

    <style>
        .general-transaction-form .gt-section-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 22px 26px;
            margin-bottom: 22px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }
        .general-transaction-form .gt-section-card.gt-items-card {
            margin-bottom: 0;
        }
        .general-transaction-form .gt-card-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }
        .general-transaction-form .gt-card-title-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .general-transaction-form .gt-card-title h4 {
            margin: 0;
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
            line-height: 1.4;
        }
        .general-transaction-form .gt-card-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            border-radius: 8px;
            background: #eff6ff;
            color: #2563eb;
            font-size: 18px;
        }
        .general-transaction-form .gt-count-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 24px;
            padding: 0 8px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }
        .form-admin .form-wrapper.general-transaction-form .form-body .form-row.gt-title-field,
        .form-admin .form-wrapper.general-transaction-form .form-body .form-row.gt-status-field {
            margin-bottom: 0;
        }
        .form-admin .form-wrapper.general-transaction-form .form-body .form-row.gt-title-field .icon-input-wrap > input:focus,
        .form-admin .form-wrapper.general-transaction-form .gt-field input:focus {
            border-color: #2563eb;
            outline: none;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .form-admin .form-wrapper.general-transaction-form .form-body .form-row.gt-title-field .error,
        .form-admin .form-wrapper.general-transaction-form .form-body .form-row.gt-status-field .error {
            position: static;
            padding-top: 6px;
            color: #dc2626;
            line-height: 1.4;
        }
        .general-transaction-form .gt-view-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .general-transaction-form .gt-view-field {
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            background: #f8fafc;
        }
        .general-transaction-form .gt-view-label {
            display: block;
            margin-bottom: 6px;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
        }
        .general-transaction-form .gt-view-value {
            overflow-wrap: anywhere;
            color: #1e293b;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.5;
        }
        .general-transaction-form .gt-view-amount {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        .general-transaction-form .gt-item-row {
            display: grid;
            grid-template-columns: 36px minmax(180px, 1fr) minmax(150px, 220px) 36px;
            gap: 12px;
            align-items: end;
            padding: 12px;
            margin-bottom: 10px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
            transition: border-color 0.16s ease, background-color 0.16s ease;
        }
        .general-transaction-form .gt-item-row:focus-within {
            border-color: #bfdbfe;
            background: #ffffff;
        }
        .general-transaction-form .gt-readonly-item-row {
            grid-template-columns: 36px minmax(180px, 1fr) minmax(150px, 220px);
            align-items: center;
        }
        .general-transaction-form .gt-readonly-item-row .gt-view-field {
            padding: 8px 12px;
            background: #ffffff;
        }
        .general-transaction-form .gt-row-number {
            display: inline-flex;
            width: 32px;
            height: 32px;
            margin-bottom: 5px;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: #e2e8f0;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }
        .general-transaction-form .gt-readonly-item-row .gt-row-number {
            margin-bottom: 0;
        }
        .general-transaction-form .gt-field {
            min-width: 0;
        }
        .general-transaction-form .gt-field label {
            display: block;
            margin: 0 0 6px;
            color: #5a5e66;
            font-size: 13px;
            font-weight: 500;
            line-height: 1.4;
        }
        .general-transaction-form .gt-field label span {
            color: #fa5555;
            margin-left: 4px;
        }
        .form-admin .form-wrapper.general-transaction-form .gt-field input {
            width: 100%;
            height: 43px;
            box-sizing: border-box;
            padding: 0 14px;
            border: 1px solid #d8dce5;
            border-radius: 7px;
            background: #ffffff;
            color: #5a5e66;
            font-size: 14px;
            transition: border-color 0.2s cubic-bezier(0.645, 0.045, 0.355, 1), box-shadow 0.16s ease;
        }
        .general-transaction-form .gt-field input::placeholder {
            color: #b7bac1;
        }
        .general-transaction-form .gt-amount-field input {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        .form-admin .form-wrapper.general-transaction-form .btn-gt-add {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: 0;
            height: 38px;
            padding: 0 16px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: #ffffff;
            font-size: 12.5px;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .form-admin .form-wrapper.general-transaction-form .btn-gt-add:hover {
            background: #1d4ed8;
        }
        .form-admin .form-wrapper.general-transaction-form .btn-gt-add i {
            font-size: 16px;
            line-height: 1;
        }
        .form-admin .form-wrapper.general-transaction-form .btn-row-remove.gt-remove-row {
            width: 32px;
            min-width: 32px;
            max-width: 32px;
            height: 32px;
            min-height: 32px;
            margin: 0 auto 5px;
            padding: 0;
            line-height: 1;
            border-radius: 8px;
            border: 1px solid #fee2e2;
            background: #fef2f2;
            color: #ef4444;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(239, 68, 68, 0.05);
            transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .form-admin .form-wrapper.general-transaction-form .btn-row-remove.gt-remove-row:hover:not(:disabled) {
            background: #ef4444;
            border-color: #ef4444;
            color: #ffffff;
            transform: translateY(-1px) scale(1.05);
            box-shadow: 0 4px 10px rgba(239, 68, 68, 0.25);
        }
        .form-admin .form-wrapper.general-transaction-form .btn-row-remove.gt-remove-row i {
            font-size: 16px;
            line-height: 1;
        }
        .form-admin .form-wrapper.general-transaction-form .btn-row-remove.gt-remove-row:disabled {
            cursor: not-allowed;
            opacity: 0.45;
        }
        .general-transaction-form .gt-items-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            margin-top: 14px;
            padding: 14px 16px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .general-transaction-form .gt-items-footer--readonly {
            justify-content: flex-end;
        }
        .form-admin .form-wrapper.general-transaction-form .btn-gt-add-bottom {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            background: #ffffff;
            border: 1.5px dashed #93c5fd;
            color: #024de3;
            border-radius: 8px;
            padding: 0 16px;
            height: 36px;
            min-height: 36px;
            min-width: auto;
            line-height: 1;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(2, 77, 227, 0.04);
            transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .form-admin .form-wrapper.general-transaction-form .btn-gt-add-bottom:hover {
            background: #024de3;
            border-color: #024de3;
            border-style: solid;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(2, 77, 227, 0.25);
        }
        .form-admin .form-wrapper.general-transaction-form .btn-gt-add-bottom i {
            font-size: 17px;
            line-height: 1;
        }
        .general-transaction-form .gt-total {
            display: inline-flex;
            align-items: baseline;
            gap: 12px;
            margin-left: auto;
        }
        .general-transaction-form .gt-total-label {
            color: #475569;
            font-size: 13.5px;
            font-weight: 600;
        }
        .general-transaction-form .gt-total output {
            color: #2563eb;
            font-size: 20px;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
        }
        .form-admin .form-wrapper.general-transaction-form .gt-items-errors {
            position: static;
            display: block;
            padding: 9px 12px;
            margin: 0 0 12px;
            border-left: 3px solid #ef4444;
            border-radius: 5px;
            background: #fef2f2;
            color: #dc2626;
            font-size: 12.5px;
            line-height: 1.4;
        }
        .form-admin .form-wrapper.general-transaction-form .form-button {
            flex-wrap: wrap;
        }
        @media (max-width: 760px) {
            .form-admin .form-wrapper.general-transaction-form {
                padding: 0 16px 24px;
            }
            .form-admin .form-wrapper.general-transaction-form .form-body {
                padding: 18px;
            }
            .general-transaction-form .gt-section-card {
                padding: 16px;
            }
            .general-transaction-form .gt-view-grid {
                grid-template-columns: 1fr;
            }
            .form-admin .form-wrapper.general-transaction-form .form-body .row-2 {
                gap: 16px;
            }
            .form-admin .form-wrapper.general-transaction-form .form-body .row-2 > * {
                width: 100%;
            }
            .general-transaction-form .gt-item-row {
                grid-template-columns: 32px minmax(0, 1fr) 32px;
                align-items: end;
            }
            .general-transaction-form .gt-amount-field {
                grid-column: 2 / 3;
            }
            .general-transaction-form .gt-remove-row {
                grid-column: 3 / 4;
                grid-row: 1;
            }
            .general-transaction-form .gt-readonly-item-row {
                grid-template-columns: 32px minmax(0, 1fr);
                align-items: start;
            }
            .general-transaction-form .gt-readonly-item-row .gt-view-field:last-child {
                grid-column: 2 / 3;
            }
        }
    </style>

    <div class="form-admin" @if (!$readonly) x-data="xGeneralTransactionForm(@js($formItems))" @endif>
        <div class="form-bg"></div>
        @if ($readonly)
            <div class="form-wrapper general-transaction-form">
                <div class="form-header">
                    <h3>
                        <i data-feather="arrow-left" s-click-link="{!! route('admin-' . $routeName . '-list', $returnStatus) !!}"></i>
                        {{ __('general_transaction.detail.heading') }}
                    </h3>
                </div>
                <div class="form-body">
                    <section class="gt-section-card" aria-labelledby="gt-transaction-heading">
                        <div class="gt-card-title">
                            <div class="gt-card-title-left">
                                <span class="gt-card-icon" aria-hidden="true"><i class="bx bx-receipt"></i></span>
                                <h4 id="gt-transaction-heading">{{ __('general_transaction.detail.heading') }}</h4>
                            </div>
                        </div>
                        <div class="gt-view-grid">
                            <div class="gt-view-field">
                                <span class="gt-view-label">{{ __('general_transaction.table.title') }}</span>
                                <div class="gt-view-value">{{ $data->title }}</div>
                            </div>
                            <div class="gt-view-field">
                                <span class="gt-view-label">{{ __('global.form.status.label') }}</span>
                                <div class="gt-view-value">
                                    {{ (int) ($data->status ?? 1) === 2 ? __('global.form.status.disable') : __('global.form.status.active') }}
                                </div>
                            </div>
                            <div class="gt-view-field">
                                <span class="gt-view-label">{{ __('general_transaction.table.created_at') }}</span>
                                <div class="gt-view-value">{{ $data->created_at?->format('Y-m-d H:i:s') }}</div>
                            </div>
                            <div class="gt-view-field">
                                <span class="gt-view-label">{{ __('general_transaction.table.created_by') }}</span>
                                <div class="gt-view-value">{{ $data->creator_name }}</div>
                            </div>
                            <div class="gt-view-field">
                                <span class="gt-view-label">{{ __('general_transaction.table.total') }}</span>
                                <div class="gt-view-value gt-view-amount">{{ number_format((float) $data->total_amount, 2) }}</div>
                            </div>
                        </div>
                    </section>

                    <section class="gt-section-card gt-items-card" aria-labelledby="gt-items-heading">
                        <div class="gt-card-title">
                            <div class="gt-card-title-left">
                                <span class="gt-card-icon" aria-hidden="true"><i class="bx bx-list-ul"></i></span>
                                <h4 id="gt-items-heading">{{ __('general_transaction.form.items') }}</h4>
                                <span class="gt-count-badge">{{ $data->items->count() }}</span>
                            </div>
                        </div>
                        @foreach ($data->items as $index => $item)
                            <div class="gt-item-row gt-readonly-item-row">
                                <span class="gt-row-number" aria-hidden="true">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                <div class="gt-view-field">
                                    <span class="gt-view-label">{{ __('general_transaction.form.remark') }}</span>
                                    <div class="gt-view-value">{{ $item->remark ?: '—' }}</div>
                                </div>
                                <div class="gt-view-field">
                                    <span class="gt-view-label">{{ __('general_transaction.form.amount') }}</span>
                                    <div class="gt-view-value gt-view-amount">{{ number_format((float) $item->amount, 2) }}</div>
                                </div>
                            </div>
                        @endforeach

                        <div class="gt-items-footer gt-items-footer--readonly">
                            <div class="gt-total">
                                <span class="gt-total-label">{{ __('general_transaction.table.total') }}:</span>
                                <output>{{ number_format((float) $data->total_amount, 2) }}</output>
                            </div>
                        </div>
                    </section>

                    <div class="form-button">
                        @if (!$data->trashed())
                            @can('general-transaction-update')
                                <button type="button" color="primary" s-click-link="{!! route('admin-' . $routeName . '-edit', $data->id) !!}">
                                    <i data-feather="edit"></i>
                                    <span>{{ __('global.action.edit') }}</span>
                                </button>
                            @endcan
                        @endif
                        <button type="button" color="danger" s-click-link="{!! route('admin-' . $routeName . '-list', $returnStatus) !!}">
                            <i data-feather="x"></i>
                            <span>{{ __('global.button.back') }}</span>
                        </button>
                    </div>
                </div>
                <div class="form-footer"></div>
            </div>
        @else
            <form id="form" class="form-wrapper general-transaction-form" method="POST"
                action="{{ route('admin-' . $routeName . '-save', $id) }}">
                {{ csrf_field() }}
                <div class="form-header">
                    <h3>
                        <i data-feather="arrow-left" s-click-link="{!! route('admin-' . $routeName . '-list', $returnStatus) !!}"></i>
                        {{ $id ? __('general_transaction.form.edit_title') : __('general_transaction.form.create_title') }}
                    </h3>
                </div>
                <div class="form-body">
                    @if (session('error'))
                        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
                    @endif

                    <section class="gt-section-card" aria-labelledby="gt-transaction-heading">
                        <div class="gt-card-title">
                            <div class="gt-card-title-left">
                                <span class="gt-card-icon" aria-hidden="true"><i class="bx bx-receipt"></i></span>
                                <h4 id="gt-transaction-heading">{{ __('general_transaction.detail.heading') }}</h4>
                            </div>
                        </div>
                        <div class="row-2">
                            <div class="form-row gt-title-field">
                                <label for="general-transaction-title">{{ __('general_transaction.form.title') }} <span>*</span></label>
                                <div class="icon-input-wrap">
                                    <input type="text" name="title" id="general-transaction-title" maxlength="255"
                                        value="{{ $formTitle }}" required autocomplete="off"
                                        placeholder="{{ __('general_transaction.form.title_placeholder') }}">
                                    <i class='bx bx-edit-alt' aria-hidden="true"></i>
                                </div>
                                @error('title')
                                    <label class="error" role="alert">{{ $message }}</label>
                                @enderror
                            </div>

                            <div class="form-row gt-status-field" x-id="['general-transaction-status']">
                                <label :for="$id('general-transaction-status')">@lang('global.form.status.label') <span>*</span></label>
                                <div class="select2Group">
                                    <select name="status" :id="$id('general-transaction-status')" class="SelectField select2" x-ref="statusSelect">
                                        @foreach (config('dummy.status') as $key => $item)
                                            <option value="{{ $key }}" {{ (string) $formStatus === (string) $key ? 'selected' : '' }}>
                                                {{ $key == 1 ? __('global.form.status.active') : __('global.form.status.disable') }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                @error('status')
                                    <label class="error" role="alert">{{ $message }}</label>
                                @enderror
                            </div>
                        </div>
                    </section>

                    <section class="gt-section-card gt-items-card" aria-labelledby="gt-items-heading">
                        <div class="gt-card-title">
                            <div class="gt-card-title-left">
                                <span class="gt-card-icon" aria-hidden="true"><i class="bx bx-list-ul"></i></span>
                                <h4 id="gt-items-heading">{{ __('general_transaction.form.items') }}</h4>
                                <span class="gt-count-badge" x-text="items.length"></span>
                            </div>
                            <button type="button" class="btn-gt-add" @click="addItem()"
                                aria-label="{{ __('general_transaction.form.add_item') }}" title="{{ __('general_transaction.form.add_item') }}">
                                <i class="bx bx-plus" aria-hidden="true"></i>
                                <span>{{ __('general_transaction.form.add_item') }}</span>
                            </button>
                        </div>

                        @foreach ($errors->getMessages() as $errorKey => $messages)
                            @if ($errorKey === 'items' || str_starts_with($errorKey, 'items.'))
                                @foreach ($messages as $message)
                                    <label class="error gt-items-errors" role="alert">{{ $message }}</label>
                                @endforeach
                            @endif
                        @endforeach

                        <template x-for="(item, index) in items" :key="item.key">
                            <div class="gt-item-row">
                                <span class="gt-row-number" aria-hidden="true" x-text="String(index + 1).padStart(2, '0')"></span>
                                <div class="gt-field gt-remark-field" x-id="['gt-remark']">
                                    <label :for="$id('gt-remark')">{{ __('general_transaction.form.remark') }}</label>
                                    <input type="text" :id="$id('gt-remark')" :name="'items[' + index + '][remark]'"
                                        x-model="item.remark" maxlength="1000"
                                        placeholder="{{ __('general_transaction.form.remark_placeholder') }}">
                                </div>
                                <div class="gt-field gt-amount-field" x-id="['gt-amount']">
                                    <label :for="$id('gt-amount')">{{ __('general_transaction.form.amount') }} <span>*</span></label>
                                    <input type="number" :id="$id('gt-amount')" :name="'items[' + index + '][amount]'"
                                        x-model="item.amount" step="0.01" inputmode="decimal" required>
                                </div>
                                <button type="button" class="btn-row-remove gt-remove-row" @click="removeItem(index)"
                                    :disabled="items.length <= 1" :aria-label="@js(__('general_transaction.form.remove_item'))"
                                    title="{{ __('general_transaction.form.remove_item') }}">
                                    <i class="bx bx-trash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </template>

                        <div class="gt-items-footer">
                            <button type="button" class="btn-gt-add-bottom" @click="addItem()">
                                <i class="bx bx-plus-circle" aria-hidden="true"></i>
                                <span>{{ __('general_transaction.form.add_item') }}</span>
                            </button>
                            <div class="gt-total" aria-live="polite">
                                <span class="gt-total-label">{{ __('general_transaction.form.running_total') }}:</span>
                                <output x-text="formatTotal()">0.00</output>
                            </div>
                        </div>
                    </section>

                    <div class="form-button">
                        <button type="submit" color="primary">
                            <i data-feather="save"></i>
                            <span>{{ $id ? __('global.button.update') : __('global.button.submit') }}</span>
                        </button>
                        @if (!$id)
                            <button type="submit" name="save_opt" value="save_new" color="success">
                                <i data-feather="save"></i>
                                <span>{{ __('global.button.save_new') }}</span>
                            </button>
                        @endif
                        <button color="danger" type="button" s-click-link="{!! route('admin-' . $routeName . '-list', $returnStatus) !!}">
                            <i data-feather="x"></i>
                            <span>{{ __('global.button.cancel') }}</span>
                        </button>
                    </div>
                </div>
                <div class="form-footer"></div>
            </form>
        @endif
    </div>
@stop

@section('script')
    <script>
        (function() {
            const registerGeneralTransactionForm = () => {
                Alpine.data('xGeneralTransactionForm', (initialItems) => ({
                    items: (Array.isArray(initialItems) && initialItems.length ? initialItems : [{ key: 'row-0', remark: '', amount: '0.00' }])
                        .map((item, index) => ({
                            key: item.key || ('row-' + index),
                            remark: item.remark || '',
                            amount: item.amount === null || item.amount === undefined || item.amount === '' ? '0.00' : String(item.amount),
                        })),

                    init() {
                        this.$nextTick(() => this.initStatusSelect());
                    },

                    initStatusSelect() {
                        if (!window.jQuery || !$.fn.select2 || !this.$refs.statusSelect) return;

                        const $select = $(this.$refs.statusSelect);
                        if ($select.hasClass('select2-hidden-accessible')) return;

                        $select.select2({
                            width: '100%',
                        }).on('select2:open', function () {
                            if (typeof window.$select2FocusInputSearch === 'function') {
                                window.$select2FocusInputSearch();
                            }
                        });
                    },

                    addItem() {
                        this.items.push({ key: 'row-' + Date.now() + '-' + Math.random().toString(36).slice(2), remark: '', amount: '0.00' });
                    },

                    removeItem(index) {
                        if (this.items.length > 1) this.items.splice(index, 1);
                    },

                    amountToCents(value) {
                        const match = String(value || '0').match(/^(-?)(\d+)(?:\.(\d{0,2}))?$/);
                        if (!match) return 0n;
                        const cents = (BigInt(match[2]) * 100n) + BigInt(((match[3] || '') + '00').slice(0, 2));
                        return match[1] === '-' ? -cents : cents;
                    },

                    formatTotal() {
                        const cents = this.items.reduce((total, item) => total + this.amountToCents(item.amount), 0n);
                        const absolute = cents < 0n ? -cents : cents;
                        const formatted = String(absolute / 100n) + '.' + String(absolute % 100n).padStart(2, '0');
                        return cents < 0n ? '-' + formatted : formatted;
                    },
                }));
            };

            if (window.Alpine) registerGeneralTransactionForm();
            else document.addEventListener('alpine:init', registerGeneralTransactionForm);
        })();
    </script>
@stop
