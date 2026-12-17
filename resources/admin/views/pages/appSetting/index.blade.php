@extends('admin::shared.layout')
@section('layout')
    @include('admin::shared.header', ['header_name' => __('app_setting.title')])

    @php
        $activeParams = array_merge(request()->except(['page', 'status']), ['status' => 1]);
        $disableParams = array_merge(request()->except(['page', 'status']), ['status' => 2]);
        $trashParams = array_merge(request()->except(['page', 'status']), ['status' => 'trash']);
    @endphp

    <div class="content-wrapper" id="app" x-data="xAppSettingList">
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        @component('admin::components.listingData', [
            'routeName' => $routeName,
            'createName' => __('app_setting.button.create'),
            'createPermission' => 'app-setting-create',
            'showCreate' => $status !== 'trash',
            'showSearch' => true,
            'showSearchButton' => true,
            'showTabs' => true,
            'filterStatus' => false,
            'data' => $data,
            'status' => $status,
            'emptyTitle' => __('app_setting.empty.title'),
            'emptyMessage' => __('app_setting.empty.description'),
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
                ['field' => 'display_key', 'title' => __('app_setting.table.key'), 'class' => 'text left', 'colVal' => 26],
                ['field' => 'display_value', 'title' => __('app_setting.table.value'), 'class' => 'text left', 'colVal' => 32],
                ['field' => 'display_user_name', 'title' => __('app_setting.table.user'), 'class' => 'text left', 'colVal' => 15],
                ['field' => 'display_updated_at', 'title' => __('app_setting.table.updated_at'), 'class' => '', 'colVal' => 14],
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
                                    'title' => __('app_setting.action.view'),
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
    </div>
@stop

@section('script')
    <script>
        (function() {
            const registerAppSettingList = () => {
                Alpine.data('xAppSettingList', () => ({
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
                                if (result) {
                                    reloadData(@json(url()->full()));
                                }
                            },
                        });
                    },
                }));
            };

            if (window.Alpine) {
                registerAppSettingList();
            } else {
                document.addEventListener('alpine:init', registerAppSettingList);
            }
        })();
    </script>
@stop
