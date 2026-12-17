@php
    $hasFilter = request()->filled('search') || request()->filled('from_date') || request()->filled('to_date');
@endphp

<div class="gt-filter-search" x-id="['general-transaction-search']">
    <label class="sr-only" :for="$id('general-transaction-search')">
        {{ __('general_transaction.filter.search') }}
    </label>
    <input type="search" name="search" :id="$id('general-transaction-search')" maxlength="255"
        value="{{ request('search') }}"
        placeholder="{{ __('general_transaction.filter.search') }}"
        aria-label="{{ __('general_transaction.filter.search') }}">
</div>

<div class="gt-filter-date" x-id="['general-transaction-from-date']">
    <label class="sr-only" :for="$id('general-transaction-from-date')">
        {{ __('general_transaction.filter.from_date') }}
    </label>
    <div class="filter-date-input" @click="$refs.fromDate.focus()">
        <input type="text" name="from_date" :id="$id('general-transaction-from-date')"
            x-ref="fromDate" class="filter-input" value="{{ request('from_date') }}"
            autocomplete="off" placeholder="{{ __('general_transaction.filter.from_date') }}">
        <i class="bx bx-calendar" aria-hidden="true"></i>
    </div>
</div>

<div class="gt-filter-date" x-id="['general-transaction-to-date']">
    <label class="sr-only" :for="$id('general-transaction-to-date')">
        {{ __('general_transaction.filter.to_date') }}
    </label>
    <div class="filter-date-input" @click="$refs.toDate.focus()">
        <input type="text" name="to_date" :id="$id('general-transaction-to-date')"
            x-ref="toDate" class="filter-input" value="{{ request('to_date') }}"
            autocomplete="off" placeholder="{{ __('general_transaction.filter.to_date') }}">
        <i class="bx bx-calendar" aria-hidden="true"></i>
    </div>
</div>

@if ($hasFilter)
    <a href="{{ route('admin-' . ($routeName ?? 'general-transaction') . '-list', $status ?? 1) }}"
        class="btn-clear-filter"
        title="{{ __('global.button.reset') }}"
        aria-label="{{ __('global.button.reset') }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </a>
@endif

@if ($errors->has('from_date') || $errors->has('to_date') || $errors->has('search'))
    <span class="gt-filter-error" role="alert">
        {{ $errors->first('from_date') ?: ($errors->first('to_date') ?: $errors->first('search')) }}
    </span>
@endif
