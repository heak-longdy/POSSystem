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
        $formKey = old('key', $data?->key ?? '');
        if (!is_scalar($formKey)) {
            $formKey = $data?->key ?? '';
        }
        $formValue = old('value', $data?->value ?? '');
        if (!is_scalar($formValue)) {
            $formValue = $data?->value ?? '';
        }
        $formStatus = old('status', $data?->status ?? 1);
        if (!is_scalar($formStatus)) {
            $formStatus = $data?->status ?? 1;
        }
    @endphp

    <style>
        .app-setting-form .as-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }
        .app-setting-form .as-detail-field {
            padding: 12px 14px;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            background: #f8fafc;
            min-width: 0;
        }
        .app-setting-form .as-detail-field--full {
            grid-column: 1 / -1;
        }
        .app-setting-form .as-detail-label {
            display: block;
            margin-bottom: 6px;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
        }
        .app-setting-form .as-detail-value {
            overflow-wrap: anywhere;
            white-space: normal;
            text-align: left;
            color: #1e293b;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.5;
        }
        .app-setting-form .as-detail-value--pre {
            white-space: pre-wrap;
        }
        .app-setting-form .as-hint {
            margin-top: 6px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.4;
        }
        .form-admin .form-wrapper.app-setting-form .form-body .form-row .error {
            position: static;
            padding-top: 6px;
            color: #dc2626;
            line-height: 1.4;
        }
        @media (max-width: 760px) {
            .app-setting-form .as-detail-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="form-admin" @if (!$readonly) x-data="xAppSettingForm" @endif>
        <div class="form-bg"></div>

        @if ($readonly)
            <div class="form-wrapper app-setting-form">
                <div class="form-header">
                    <h3>
                        <i data-feather="arrow-left" s-click-link="{!! route('admin-' . $routeName . '-list', $returnStatus) !!}"></i>
                        {{ __('app_setting.detail.heading') }}
                    </h3>
                </div>
                <div class="form-body">
                    <div class="as-detail-grid">
                        <div class="as-detail-field">
                            <span class="as-detail-label">{{ __('app_setting.table.key') }}</span>
                            <div class="as-detail-value">{{ $data->key }}</div>
                        </div>
                        <div class="as-detail-field">
                            <span class="as-detail-label">{{ __('global.form.status.label') }}</span>
                            <div class="as-detail-value">{{ (int) ($data->status ?? 1) === 2 ? __('global.form.status.disable') : __('global.form.status.active') }}</div>
                        </div>
                        <div class="as-detail-field">
                            <span class="as-detail-label">{{ __('app_setting.table.user') }}</span>
                            <div class="as-detail-value">{{ $data->user?->name ?? '---' }}</div>
                        </div>
                        <div class="as-detail-field">
                            <span class="as-detail-label">{{ __('app_setting.table.updated_at') }}</span>
                            <div class="as-detail-value">{{ $data->updated_at?->format('Y-m-d H:i:s') ?? '---' }}</div>
                        </div>
                        <div class="as-detail-field as-detail-field--full">
                            <span class="as-detail-label">{{ __('app_setting.table.value') }}</span>
                            <div class="as-detail-value as-detail-value--pre">{{ ($data->value !== null && $data->value !== '') ? $data->value : '---' }}</div>
                        </div>
                    </div>

                    <div class="form-button">
                        @if (!$data->trashed())
                            @can('app-setting-update')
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
            <form id="form" class="form-wrapper app-setting-form" method="POST"
                action="{{ route('admin-' . $routeName . '-save', $id) }}">
                {{ csrf_field() }}
                <div class="form-header">
                    <h3>
                        <i data-feather="arrow-left" s-click-link="{!! route('admin-' . $routeName . '-list', $returnStatus) !!}"></i>
                        {{ $id ? __('app_setting.form.edit_title') : __('app_setting.form.create_title') }}
                    </h3>
                </div>
                <div class="form-body">
                    @if (session('error'))
                        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
                    @endif

                    <div class="row-2">
                        <div class="form-row">
                            <label for="app-setting-key">{{ __('app_setting.form.key') }} <span>*</span></label>
                            <div class="icon-input-wrap">
                                <input type="text" name="key" id="app-setting-key" maxlength="191"
                                    value="{{ $formKey }}" required autocomplete="off"
                                    placeholder="{{ __('app_setting.form.key_placeholder') }}">
                                <i class='bx bx-key' aria-hidden="true"></i>
                            </div>
                            <small class="as-hint">{{ __('app_setting.form.key_hint') }}</small>
                            @error('key')
                                <label class="error" role="alert">{{ $message }}</label>
                            @enderror
                        </div>

                        <div class="form-row" x-id="['app-setting-status']">
                            <label :for="$id('app-setting-status')">@lang('global.form.status.label') <span>*</span></label>
                            <div class="select2Group">
                                <select name="status" :id="$id('app-setting-status')" class="SelectField select2" x-ref="statusSelect">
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

                    <div class="row-1">
                        <div class="form-row">
                            <label for="app-setting-value">{{ __('app_setting.form.value') }}</label>
                            <textarea name="value" id="app-setting-value" rows="5"
                                placeholder="{{ __('app_setting.form.value_placeholder') }}">{{ $formValue }}</textarea>
                            @error('value')
                                <label class="error" role="alert">{{ $message }}</label>
                            @enderror
                        </div>
                    </div>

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
            const registerAppSettingForm = () => {
                Alpine.data('xAppSettingForm', () => ({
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
                }));
            };

            if (window.Alpine) {
                registerAppSettingForm();
            } else {
                document.addEventListener('alpine:init', registerAppSettingForm);
            }
        })();
    </script>
@stop
