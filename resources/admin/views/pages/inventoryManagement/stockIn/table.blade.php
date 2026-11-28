<div class="table">
    @if ($data->count() > 0)
        <div class="table-wrapper">
            <div class="table-header">
                <div class="row table-row-5">
                    <span>{{ __('global.table.no') }}</span>
                </div>
                <div class="row table-row-6">
                    <span>{{ __('stock_in.table.id') }}</span>
                </div>
                <div class="row table-row-14 textLeft">
                    <span>{{ __('stock_in.table.supplier') }}</span>
                </div>
                <div class="row table-row-13 textLeft">
                    <span>{{ __('stock_in.table.shop') }}</span>
                </div>
                <div class="row table-row-9">
                    <span>{{ __('stock_in.table.date') }}</span>
                </div>
                <div class="row table-row-9 textRight">
                    <span>{{ __('stock_in.table.total_amount') }}</span>
                </div>
                <div class="row table-row-9 textRight">
                    <span>{{ __('stock_in.table.paid_amount') }}</span>
                </div>
                <div class="row table-row-9 textRight">
                    <span>{{ __('stock_in.table.remaining_amount') }}</span>
                </div>
                <div class="row table-row-9">
                    <span>{{ __('stock_in.table.order_status') }}</span>
                </div>
                <div class="row table-row-7">
                    <span>{{ __('stock_in.table.payment_status') }}</span>
                </div>
                <div class="row table-row-10">
                    <span>{{ __('stock_in.table.action') }}</span>
                </div>
            </div>
            <div class="table-body">
                @foreach ($data as $index => $item)
                    <div class="column">
                        <div class="row table-row-5">
                            <span>{!! $data->currentPage() * $data->perPage() - $data->perPage() + ($index + 1) !!}</span>
                        </div>
                        <div class="row table-row-6">
                            @if (\App\Support\AdminPermissions::allowsAction($routeName, 'view'))
                                <a href="{!! route('admin-' . $routeName . '-view', $item->id) !!}" class="po-number-link">
                                    <strong>{{ $item->id }}</strong>
                                </a>
                            @else
                                <span>{{ $item->id }}</span>
                            @endif
                        </div>
                        <div class="row table-row-14 textLeft">
                            <span>{{ $item->supplier_title }}</span>
                        </div>
                        <div class="row table-row-13 textLeft">
                            <span>{{ $item->shop_title }}</span>
                        </div>
                        <div class="row table-row-9">
                            <span>{{ $item->created_date }}</span>
                        </div>
                        <div class="row table-row-9 textRight font-bold text-slate-700">
                            <span>{{ $item->formatted_total_amount }}</span>
                        </div>
                        <div class="row table-row-9 textRight font-semibold text-emerald-600">
                            <span>{{ $item->formatted_paid_amount }}</span>
                        </div>
                        <div class="row table-row-9 textRight font-semibold {{ $item->remaining_amount > 0 ? 'text-rose-600' : 'text-slate-500' }}">
                            <span>{{ $item->formatted_remaining_amount }}</span>
                        </div>
                        <div class="row table-row-9">
                            @php
                                $statusClass = match($item->order_status) {
                                    'draft' => 'badge-draft',
                                    'ordered' => 'badge-ordered',
                                    'partial_received' => 'badge-partial',
                                    'received' => 'badge-received',
                                    'cancelled' => 'badge-cancelled',
                                    default => 'badge-default',
                                };
                            @endphp
                            <span class="status-badge {{ $statusClass }}">
                                {{ $item->order_status_title }}
                            </span>
                        </div>
                        <div class="row table-row-7">
                            @php
                                $payClass = match($item->payment_status) {
                                    'unpaid' => 'badge-unpaid',
                                    'partial' => 'badge-partial',
                                    'paid' => 'badge-paid',
                                    default => 'badge-default',
                                };
                            @endphp
                            <span class="status-badge {{ $payClass }}">
                                {{ $item->payment_status_title }}
                            </span>
                        </div>
                        <div class="row table-row-10 action-cell">
                            <div class="action-buttons-wrap">
                                @if (\App\Support\AdminPermissions::allowsAction($routeName, 'view'))
                                    <a href="{!! route('admin-' . $routeName . '-view', $item->id) !!}" class="btn-action-icon" title="{{ __('global.action.view') }}">
                                        <i class='bx bx-show'></i>
                                    </a>
                                @endif
                                @if (!$item->trashed())
                                    @if ($item->can_edit && \App\Support\AdminPermissions::allowsAction($routeName, 'edit'))
                                        <a href="{!! route('admin-' . $routeName . '-edit', $item->id) !!}" class="btn-action-icon" title="{{ __('global.action.edit') }}">
                                            <i class='bx bx-edit-alt'></i>
                                        </a>
                                    @endif
                                    @if ($item->can_receive && \App\Support\AdminPermissions::allowsAction($routeName, 'full-receive'))
                                        <button type="button" class="btn-action-icon text-success" title="{{ __('stock_in.action.fully_received') ?? 'Fully Received' }}"
                                            @click="markAsFullyReceived({{ $item }})">
                                            <i class='bx bx-check-double'></i>
                                        </button>
                                    @endif
                                    @if ($item->can_pay && \App\Support\AdminPermissions::allowsAction($routeName, 'add-payment'))
                                        <button type="button" class="btn-action-icon text-success" title="{{ __('stock_in.button.add_payment') ?? 'Add Payment' }}"
                                            @click="openAddPaymentModal({{ $item }})">
                                            <i class='bx bx-plus-circle'></i>
                                        </button>
                                    @endif
                                    @if ($item->can_pay && \App\Support\AdminPermissions::allowsAction($routeName, 'paid'))
                                        <button type="button" class="btn-action-icon text-success" title="{{ __('stock_in.action.mark_as_paid') ?? 'Payment Status (Paid)' }}"
                                            @click="markAsPaid({{ $item }})">
                                            <i class='bx bx-credit-card-front'></i>
                                        </button>
                                    @endif
                                    @if ($item->can_delete && \App\Support\AdminPermissions::allowsAction($routeName, 'delete'))
                                        <button type="button" class="btn-action-icon text-danger" title="{{ __('global.action.delete') }}"
                                            @click="verifyDelete({{ $item->id }}, '{{ $item->purchase_number ?: ($item->reference_no ?: '#' . $item->id) }}')">
                                            <i class='bx bx-trash'></i>
                                        </button>
                                    @endif
                                @else
                                    @if (\App\Support\AdminPermissions::allowsAction($routeName, 'restore'))
                                        <button type="button" class="btn-action-icon text-success" title="{{ __('global.action.restore') }}"
                                            @click="verifyRestore({{ $item->id }}, '{{ $item->purchase_number ?: ($item->reference_no ?: '#' . $item->id) }}')">
                                            <i class='bx bx-refresh'></i>
                                        </button>
                                    @endif
                                    @if (\App\Support\AdminPermissions::allowsAction($routeName, 'destroy'))
                                        <button type="button" class="btn-action-icon text-danger" title="{{ __('global.action.destroy') }}"
                                            @click="verifyDestroy({{ $item->id }}, '{{ $item->purchase_number ?: ($item->reference_no ?: '#' . $item->id) }}')">
                                            <i class='bx bx-x-circle'></i>
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="table-footer">
                @include('admin::components.pagination', ['paginate' => $data])
            </div>
        </div>
    @else
        @component('admin::components.empty', [
            'name' => __('stock_in.empty.title'),
            'msg' => __('stock_in.empty.description'),
            'permission' => 'stock-in-create',
            'url' => route('admin-stock-in-create'),
            'button' => __('stock_in.button.create'),
        ])
        @endcomponent
    @endif
</div>
