@extends('layouts.restaurant')
@section('title', 'Reports')
@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/report-workspaces.css') }}">
@endpush

@section('contents')
@php
    $tabs = ['sales' => 'Sales overview', 'menu' => 'Menu performance', 'payments' => 'Payments'];
    $section = $reportOptions['section'];
    $rankChoices = ['popular' => 'Most sold', 'least' => 'Least sold', 'revenue' => 'Highest revenue'];
    $rankByRevenue = $reportOptions['rank'] === 'revenue';
    $presetChoices = ['custom' => 'Custom range', 'today' => 'Today', 'week' => 'This week to date', 'month' => 'This month to date', 'rolling' => 'Last 7 days'];
    $methodChoices = ['cash' => 'Cash', 'gcash' => 'GCash'];
    $statusChoices = ['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $appliedPreset = $reportOptions['preset'] ?? (isset($reportOptions['from']) || isset($reportOptions['to']) ? 'custom' : 'today');
    $preset = old('preset', $appliedPreset);
    $staffChoices = $staff->mapWithKeys(fn ($creator) => [$creator->id => $creator->name.' ('.$creator->roleLabel().')']);
    $appliedFilters = array_filter([
        'Payment method' => $methodChoices[$reportOptions['method'] ?? ''] ?? null,
        'Order status' => $statusChoices[$reportOptions['status'] ?? ''] ?? null,
        'Order creator' => !empty($reportOptions['staff']) ? ($staff->firstWhere('id', $reportOptions['staff'])?->name ?? 'Account #'.$reportOptions['staff']) : null,
    ], fn ($value) => $value !== null);
    $presentation = Illuminate\Support\Arr::only($reportOptions, ['section', 'group', 'chart', 'rank', 'payment_sort']);
    $appliedDates = ['preset' => $appliedPreset] + ($appliedPreset === 'custom' ? ['from' => $from, 'to' => $to] : []);
    $secondaryOptions = Illuminate\Support\Arr::only($reportOptions, ['method', 'status', 'staff']);
    $resetOptions = $presentation + $appliedDates;
    $dateError = $errors->hasAny(['from', 'to', 'preset']);
    $filterError = $errors->hasAny(['method', 'status', 'staff']);
    $paymentSortChoices = ['latest' => 'Newest payment', 'oldest' => 'Oldest payment', 'value' => 'Highest order value'];
    $printOptions = ['preset' => 'custom', 'from' => $from, 'to' => $to] + $reportOptions;
@endphp

<section class="admin-screen admin-screen-reports" @if($printing) data-report-print @endif>
    <header class="mod-heading"><div><h1>{{ $canReconcile ? 'Operational Reports' : 'Service Reports' }}</h1><p>Compare recorded sales, menu performance, and payments.</p></div>
        @if($printing)
            <button class="button button-secondary" type="button" data-print><x-restaurant-icon name="print" /> Print report</button>
        @else
            <div class="report-print-action">
                <a class="button button-secondary report-print-link" data-report-print-link href="{{ route('restaurant.reports.print', $printOptions) }}"><x-restaurant-icon name="print" /> Print report</a>
                <p class="report-print-status" data-report-print-status role="status"></p>
            </div>
        @endif
    </header>
    @unless($printing)
    <x-restaurant-errors />
    <section class="panel admin-section admin-report-controls" aria-labelledby="payment-range-title">
        <header class="admin-section-heading"><h2 id="payment-range-title">Payment date range</h2></header>
        <div class="report-date-toolbar" data-report-date-toolbar @if($dateError) data-date-editing @endif>
            <form id="report-date-form" method="GET" action="{{ route('restaurant.reports') }}">
                @foreach($presentation + $secondaryOptions as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}" @if($name === 'section') data-report-section @endif>
                @endforeach
                <x-restaurant-filter name="preset" label="Date preset" :all="null" :selected="$preset" :options="$presetChoices" />
                <div id="report-custom-fields" data-report-dates>
                    @foreach(['from' => $from, 'to' => $to] as $field => $value)
                        <div class="admin-field">
                            <label for="report-{{ $field }}">{{ ucfirst($field) }}</label>
                            <input id="report-{{ $field }}" name="{{ $field }}" type="date" value="{{ old($field, $value) }}" @disabled($preset !== 'custom')
                                @if($errors->has($field)) aria-invalid="true" aria-describedby="report-{{ $field }}-error" @endif>
                            @error($field)<small class="mod-field-error" id="report-{{ $field }}-error">{{ $message }}</small>@enderror
                        </div>
                    @endforeach
                </div>
            </form>
            <details class="mod-filter-toggle" data-filter-panel @if($filterError) open @endif>
                <summary id="report-filter-trigger"><x-restaurant-icon name="filter" /> Filters
                    @if($appliedFilters)<span class="workspace-filter-count">{{ count($appliedFilters) }}<span class="sr-only"> applied {{ Str::plural('filter', count($appliedFilters)) }}</span></span>@endif
                </summary>
                <form id="report-secondary-form" class="mod-filter-controls" method="GET" action="{{ route('restaurant.reports') }}#report-filter-trigger" aria-label="Secondary report filters">
                    @foreach($presentation + $appliedDates as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}" @if($name === 'section') data-report-section @endif>
                    @endforeach
                    <x-restaurant-filter name="method" label="Payment method" all="All methods" :selected="old('method', $secondaryOptions['method'] ?? '')" :options="$methodChoices" />
                    <x-restaurant-filter name="status" label="Order status" all="All statuses" :selected="old('status', $secondaryOptions['status'] ?? '')" :options="$statusChoices" />
                    <x-restaurant-filter name="staff" label="Order creator" all="All creators" :selected="old('staff', $secondaryOptions['staff'] ?? '')" :options="$staffChoices" />
                    <div class="workspace-filter-actions">
                        <button class="button button-primary" type="submit">Apply filters</button>
                        <a class="button button-secondary" data-report-clear-filters href="{{ route('restaurant.reports', $resetOptions) }}#report-filter-trigger">Clear filters</a>
                    </div>
                </form>
            </details>
            <button class="button button-primary" type="submit" form="report-date-form">Apply dates</button>
        </div>
        <form id="report-filters" method="GET" action="{{ route('restaurant.reports') }}">
            @foreach($appliedDates + $secondaryOptions + ['section' => $section] as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}" @if($name === 'section') data-report-section @endif>
            @endforeach
            @unless($paidCount)
                <input type="hidden" name="group" value="{{ $presentation['group'] }}">
                <input type="hidden" name="chart" value="{{ $presentation['chart'] }}">
                <input type="hidden" name="payment_sort" value="{{ $presentation['payment_sort'] }}">
            @endunless
            @if($best->isEmpty())<input type="hidden" name="rank" value="{{ $presentation['rank'] }}">@endif
        </form>
        @include('restaurant.partials.report-scope')
    </section>
    @else
        @include('restaurant.partials.report-scope')
    @endunless
    <div class="report-sections" @unless($printing) data-ui-tabs data-report-tabs @endunless>
        @unless($printing)
        <div class="report-tabs" role="tablist" aria-label="Report section">
            @foreach($tabs as $id => $label)
                <button type="button" role="tab" id="report-tab-{{ $id }}" aria-controls="report-panel-{{ $id }}" aria-selected="{{ $section === $id ? 'true' : 'false' }}" tabindex="{{ $section === $id ? '0' : '-1' }}" data-report-tab="{{ $id }}">{{ $label }}</button>
            @endforeach
        </div>
        @endunless
        <section class="report-tab-panel" id="report-panel-sales" @unless($printing) role="tabpanel" aria-labelledby="report-tab-sales" tabindex="0" @if($section !== 'sales') hidden @endif @endunless>
            <x-restaurant-summary-cards label="Paid orders overview" class="report-sales-summary" :metrics="[
                ['banknote', 'Paid order value', '₱'.number_format($orderValue, 2), 'Saved order totals'],
                ['orders', 'Paid orders', number_format($paidCount), 'Orders with payment'],
                ['reports', 'Average paid order value', $paidCount ? '₱'.number_format($orderValue / $paidCount, 2) : '—', 'Average per paid order'],
                ['menu', 'Menu items sold', number_format($menuMetrics['quantity']), 'Total quantity sold'],
            ]" />
            @if($paidCount)
                <div class="report-sales-grid">
                    @include('restaurant.partials.report-trend')
                    <section class="panel report-state-breakdown" aria-labelledby="report-status-title">
                        <h2 id="report-status-title">Order status</h2>
                        <p class="admin-section-note">Current status of paid orders</p>
                        @include('restaurant.partials.dashboard-share', ['parts' => $statusCounts->sortDesc(), 'layout' => 'bar'])
                    </section>
                </div>
            @else
                <div class="panel admin-empty"><h3>No paid orders in this range</h3><p>Apply a different payment date range.</p></div>
            @endif
        </section>
        @include('restaurant.partials.report-menu')
        @include('restaurant.partials.report-payments')
    </div>
    @unless($printing)
        <p class="report-print-notice">Open <a href="{{ route('restaurant.reports.print', $printOptions) }}">Print report</a> to print the complete report.</p>
    @endunless
</section>
@endsection
