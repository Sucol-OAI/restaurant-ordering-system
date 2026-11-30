@extends('layouts.restaurant')
@section('title', $onDashboard ? 'Dashboard' : 'Kitchen Display System')
@section('view', $onDashboard ? 'kitchen-dashboard' : 'kitchen-kds')

@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/kitchen.css') }}">
@endpush
@push('restaurant-scripts')
    <script src="{{ asset('restaurant-ui/kitchen.js') }}" defer></script>
@endpush

@section('contents')
@php
    $phases = ['pending' => ['Pending', 'clock', 'New orders will appear here.'], 'preparing' => ['Preparing', 'cutlery', 'Orders appear here when preparation starts.'], 'ready' => ['Ready', 'check', 'Orders appear here when they are ready for handoff.']];
    $metrics = ['pending' => ['Pending orders', 'clock', 'Checking eligibility'], 'preparing' => ['Preparing', 'cutlery', 'Currently being prepared'], 'ready' => ['Ready', 'check', 'Awaiting handoff'], 'all' => ['Active orders', 'layers', 'All orders in progress']];
@endphp
<section class="kitchen" aria-labelledby="kitchen-title" data-kitchen
    data-feed="{{ route('kitchen.orders.index') }}" data-prepare="{{ route('kitchen.orders.prepare', ['order' => '__ORDER__']) }}"
    data-sign-in="{{ route('login') }}" data-highlight="{{ request()->query('order', '') }}">
    <header class="kitchen-heading">
        <div><h1 id="kitchen-title">@yield('title')</h1><p class="muted">{{ $onDashboard ? 'Monitor your kitchen workload.' : 'Track orders from queue to handoff.' }}</p></div>
        <div class="kitchen-tools">
            <details class="kitchen-connection">
                <summary aria-label="Connection details"><span data-kitchen-connection>Connecting</span></summary>
                <p data-kitchen-connection-detail>Loading the first kitchen snapshot.</p>
            </details>
            <button class="button button-secondary icon-button" type="button" data-kitchen-refresh aria-label="Refresh kitchen orders" title="Refresh">
                <x-restaurant-icon name="refresh" />
            </button>
        </div>
    </header>

    <p class="kitchen-warning" data-kitchen-warning role="status" hidden></p>
    <p class="kitchen-warning" data-kitchen-session hidden>Session expired. <a href="{{ route('login') }}">Sign in again</a>.</p>
    <p class="sr-only" role="status" data-kitchen-feedback></p>

    @if($onDashboard)
        @include('restaurant.partials.dashboard-metrics', [
            'metricClass' => 'kitchen-prepared-metrics',
            'metricLabel' => 'Prepared today',
            'metrics' => [
                ['Orders prepared today', $preparedToday['orders'], 'Reached Ready today', 'orders'],
                ['Items prepared today', $preparedToday['items'], 'Item quantities on Ready tickets', 'menu'],
            ],
        ])
        <dl class="kitchen-metrics" aria-label="Kitchen workload totals" data-kitchen-content aria-busy="true">
            @foreach($metrics as $status => [$label, $icon, $detail])
                <div class="kitchen-card kitchen-{{ $status }}">
                    <dt><span class="kitchen-metric-icon"><x-restaurant-icon :name="$icon" /></span><span>{{ $label }}</span></dt>
                    <dd>
                        <strong data-kitchen-count="{{ $status }}">–</strong>
                        @if($status === 'pending')
                            <small><span data-kitchen-eligibility>{{ $detail }}</span><span class="sr-only" data-kitchen-waiting-count></span></small>
                        @else
                            <small>{{ $detail }}</small>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
        <section class="panel kitchen-workload" aria-labelledby="kitchen-workload-title">
            <h2 id="kitchen-workload-title">Kitchen workload</h2>
            <p class="muted">Current active orders by status.</p>
            <div class="kitchen-workload-body">
                <div class="kitchen-donut" aria-hidden="true">
                    <span><strong data-kitchen-count="all">–</strong>Active orders</span>
                </div>
                <dl class="kitchen-legend" aria-label="Workload chart values">
                    @foreach($phases as $status => [$label])
                        <div class="kitchen-{{ $status }}"><dt><x-restaurant-status :name="$label" /></dt>
                            <dd><strong data-kitchen-count="{{ $status }}">–</strong><span class="sr-only"> · <span data-kitchen-percent="{{ $status }}">–</span></span></dd>
                        </div>
                    @endforeach
                </dl>
                <div class="kitchen-workload-action">
                    <span class="kitchen-metric-icon"><x-restaurant-icon name="cutlery" /></span>
                    <div><h3>Kitchen Display System</h3><p class="muted">View orders and manage preparation.</p></div>
                    <a class="button button-primary" href="{{ route('kitchen.kds') }}">Open KDS <x-restaurant-icon name="arrow-right" /></a>
                </div>
            </div>
            <p class="muted kitchen-workload-empty" data-kitchen-empty>Loading the first workload snapshot…</p>
        </section>
    @else
        <div class="kitchen-filters" role="group" aria-label="Filter orders by status">
            @foreach(['all' => ['All orders', 'layers'], ...$phases] as $status => [$label, $icon])
                <button class="kitchen-card kitchen-filter kitchen-{{ $status }}" type="button" data-kitchen-filter="{{ $status }}"
                    aria-pressed="{{ $status === 'all' ? 'true' : 'false' }}" aria-controls="kitchen-queues">
                    <span class="kitchen-metric-icon"><x-restaurant-icon :name="$icon" /></span>
                    <span>{{ $label }}</span><strong data-kitchen-count="{{ $status }}">–</strong>
                </button>
            @endforeach
        </div>
        <div class="kitchen-queues" id="kitchen-queues" data-kitchen-content aria-busy="true">
            @foreach($phases as $status => [$label, $icon, $description])
                <section class="kitchen-lane kitchen-{{ $status }}" data-kitchen-lane="{{ $status }}" aria-labelledby="kitchen-lane-{{ $status }}">
                    <header><x-restaurant-icon :name="$icon" /><h2 id="kitchen-lane-{{ $status }}">{{ $label }}</h2><span class="sr-only">Orders: <span data-kitchen-count="{{ $status }}">–</span></span></header>
                    <p class="panel kitchen-lane-empty" data-kitchen-loading>Loading {{ strtolower($label) }} orders…</p>
                    <div class="panel kitchen-lane-empty" data-kitchen-no-orders hidden><x-restaurant-icon :name="$icon" /><strong>No {{ strtolower($label) }} orders</strong><p class="muted">{{ $description }}</p></div>
                    <ol class="kitchen-tickets" data-kitchen-tickets></ol>
                </section>
            @endforeach
        </div>
        <template data-kitchen-ticket>
            <li>
                <article class="panel kitchen-ticket" tabindex="-1">
                    <header><h3 data-ticket-reference></h3><span class="status" data-ticket-status></span></header>
                    <p class="kitchen-ticket-type" data-ticket-type></p>
                    <p class="kitchen-ticket-time">Placed <time data-ticket-time></time><span aria-hidden="true"> · </span><span data-ticket-age></span></p>
                    <p class="kitchen-ticket-wait" data-ticket-wait hidden><strong>Waiting for payment</strong><small>Payment must be recorded before preparation can begin.</small></p>
                    <ul class="kitchen-ticket-items" aria-label="Order items"></ul>
                    <p class="kitchen-ticket-note" data-ticket-note hidden><strong>Order note:</strong> <span></span></p>
                    <p class="kitchen-ticket-error" data-ticket-error role="status" hidden></p>
                    <p class="kitchen-handoff" data-ticket-handoff hidden><x-restaurant-icon name="check" /> Awaiting handoff</p>
                    <button class="button button-primary kitchen-ticket-action" type="button" data-ticket-action><span data-ticket-action-icon></span><span data-ticket-action-label></span></button>
                </article>
            </li>
        </template>
        <template data-kitchen-item>
            <li><span class="kitchen-quantity" data-item-quantity></span><div>
                <h4 data-item-name></h4><p class="muted" data-item-variant hidden></p>
                <p data-item-instructions hidden><strong>Prep:</strong> <span></span></p>
            </div></li>
        </template>
        <template data-kitchen-icon-preparing><x-restaurant-icon name="cutlery" /></template>
        <template data-kitchen-icon-ready><x-restaurant-icon name="check" /></template>
        <template data-kitchen-icon-dine_in><x-restaurant-icon name="tables" /></template>
        <template data-kitchen-icon-takeout><x-restaurant-icon name="orders" /></template>
    @endif
</section>
@endsection

