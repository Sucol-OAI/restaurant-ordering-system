@extends('layouts.restaurant')
@section('title', 'Reports')
@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/report-workspaces.css') }}">
@endpush
@push('restaurant-scripts')
    <script src="{{ asset('restaurant-ui/report-workspaces.js') }}" defer></script>
@endpush

@section('contents')
@php
    $tabs = ['sales' => 'Sales overview', 'menu' => 'Menu performance', 'payments' => 'Payments', 'history' => 'Order history'];
    $section = $reportOptions['section'];
    $rankChoices = ['popular' => 'Most sold', 'least' => 'Least sold', 'revenue' => 'Highest revenue'];
    $rankByRevenue = $reportOptions['rank'] === 'revenue';
    $presetChoices = ['custom' => 'Custom range', 'today' => 'Today', 'week' => 'This week to date', 'month' => 'This month to date', 'rolling' => 'Last 7 days'];
    $methodChoices = \App\Domain\Payments\PaymentOption::labels();
    $statusChoices = ['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $appliedPreset = $reportOptions['preset'] ?? (isset($reportOptions['from']) || isset($reportOptions['to']) ? 'custom' : 'today');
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
    $historySection = !$printing && $section === 'history';
    $scopeLabel = $historySection ? 'Order placement dates' : 'Payment dates';
    $scopeFallback = $historySection ? 'All orders' : ($printing ? 'None applied' : 'All payments');
    $filterError = $errors->hasAny(['method', 'status', 'staff']);
    $paymentSortChoices = ['latest' => 'Newest payment', 'oldest' => 'Oldest payment', 'value' => 'Highest order value'];
    $printOptions = ['preset' => 'custom', 'from' => $from, 'to' => $to] + $reportOptions;
@endphp

<section class="admin-screen admin-screen-reports" @if($printing) data-report-print @endif>
    <header class="mod-heading"><div><h1>{{ auth()->user()->role === 'cashier' ? 'My Reports' : 'Reports' }}</h1><p>Compare recorded sales, menu performance, and payments.</p></div>
        @if($printing)
            <button class="button button-secondary" type="button" data-print><x-restaurant-icon name="print" /> Print report</button>
        @else
            <div class="report-print-action">
                <a class="button button-secondary report-print-link" data-report-print-link href="{{ route('restaurant.reports.print', $printOptions) }}"><x-restaurant-icon name="print" /> Print report</a>
                <p class="report-print-status" data-report-print-status role="status"></p>
            </div>
        @endif
    </header>
    <div class="report-sections" @unless($printing) data-ui-tabs data-report-tabs @endunless>
        @unless($printing)
            <div class="report-navigation">
                <x-restaurant-report-categories active="operational" :dates="$appliedDates + ['group' => $reportOptions['group']]" />
                <div class="report-tabs report-secondary-tabs" role="tablist" aria-label="Operational Reports sections">
                    @foreach($tabs as $id => $label)
                        <button type="button" role="tab" id="report-tab-{{ $id }}" aria-controls="report-panel-{{ $id }}" aria-selected="{{ $section === $id ? 'true' : 'false' }}" tabindex="{{ $section === $id ? '0' : '-1' }}" data-report-tab="{{ $id }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <x-restaurant-errors />
            <x-restaurant-report-date-range :preset="$appliedPreset" :presets="$presetChoices" :from="$from" :to="$to" :parameters="$presentation + $secondaryOptions">
                <x-slot:heading data-report-range-heading>{{ $historySection ? 'Order placement date range' : 'Payment date range' }}</x-slot:heading>
                <x-slot:filters>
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
                            @if(auth()->user()->role !== 'cashier')<x-restaurant-filter name="staff" label="Order creator" all="All creators" :selected="old('staff', $secondaryOptions['staff'] ?? '')" :options="$staffChoices" />@endif
                            <div class="workspace-filter-actions">
                                <button class="button button-primary" type="submit">Apply filters</button>
                                <a class="button button-secondary" data-report-clear-filters href="{{ route('restaurant.reports', $resetOptions) }}#report-filter-trigger">Clear filters</a>
                            </div>
                        </form>
                    </details>
                </x-slot:filters>
                @include('restaurant.partials.report-scope', ['historyScope' => true])
            </x-restaurant-report-date-range>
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
        @else
            @include('restaurant.partials.report-scope')
        @endunless
        <section class="report-tab-panel" id="report-panel-sales" @unless($printing) role="tabpanel" aria-labelledby="report-tab-sales" tabindex="0" @if($section !== 'sales') hidden @endif @endunless>
            <x-restaurant-summary-cards label="Paid orders overview" class="report-sales-summary" :metrics="[
                ['banknote', 'Paid order value', '₱'.number_format($orderValue, 2), 'Saved order totals'],
                ['orders', 'Paid orders', number_format($paidCount), 'Orders with payment'],
                ['reports', 'Average paid order value', $paidCount ? '₱'.number_format($orderValue / $paidCount, 2) : '—', 'Average per paid order'],
                ['menu', 'Menu items sold', number_format($menuMetrics['quantity']), 'Total quantity sold'],
                ['user', 'Customers recorded', number_format($customers), $ordersWithoutCustomerCount ? number_format($ordersWithoutCustomerCount).' '.Str::plural('order', $ordersWithoutCustomerCount).' with no count' : 'From orders placed in this date range'],
                ['staff', 'Customers served', number_format($customersServed), $servedWithoutCount ? number_format($servedWithoutCount).' completed '.Str::plural('order', $servedWithoutCount).' with no count' : 'Completed orders placed in this date range'],
            ]" />
            @if($refundCount)
                <x-restaurant-summary-cards label="Refunds and net sales" class="report-refund-summary" :metrics="[
                    ['banknote', 'Refunds recorded', '₱'.number_format($refundValue, 2), number_format($refundCount).' '.Str::plural('refunded order', $refundCount)],
                    ['reports', 'Net sales', '₱'.number_format($netSales, 2), 'Paid order value less refunds recorded in this range'],
                ]" />
            @endif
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
        @include('restaurant.partials.report-order-history')
    </div>
    @unless($printing)
        <p class="report-print-notice">Open <a href="{{ route('restaurant.reports.print', $printOptions) }}">Print report</a> to print the complete report.</p>
    @endunless
</section>
@endsection
