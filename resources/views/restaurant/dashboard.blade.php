@extends('layouts.restaurant')

@section('title', 'Dashboard')

@section('contents')
@php
    $role = auth()->user()->role;
    $isAdmin = $role === 'admin' && auth()->user()->status === 'active';
    $isManager = $role === 'manager' && auth()->user()->status === 'active';
    $dashboardRole = $isAdmin ? 'admin' : ($isManager ? 'manager' : 'cashier');
    $dayLabel = $day->format('j M');
    $isToday = $day->isToday();
    $dayDescription = $isToday ? 'today' : 'on '.$dayLabel;
    $placedSubtitle = 'Placed '.$dayDescription;
    $metrics = [
        ['Paid order value', '₱'.number_format($sales, 2), 'Paid '.$dayDescription, 'banknote'],
        ['Orders placed', $orders, $placedSubtitle, 'orders'],
        ['Customers recorded', $customers, $ordersWithoutCustomerCount ? $ordersWithoutCustomerCount.' orders with no count' : $placedSubtitle, 'user'],
    ];
    if ($refundValue > 0) {
        $metrics[] = ['Net sales', '₱'.number_format($netSales, 2), 'Less ₱'.number_format($refundValue, 2).' in refunds', 'banknote'];
    }
    if ($isManager) {
        $metrics[] = ['Pending orders', $activeStatuses['pending'] ?? 0, 'Awaiting preparation', 'clock'];
        $metrics[] = ['Completed orders', $completedOrders, 'Completed '.$dayDescription, 'check'];
    } else {
        $metrics[] = ['Active orders', $pending, 'Orders in progress', 'clock'];
    }
    if ($isAdmin || $isManager) {
        $metrics[] = ['Orders prepared today', $preparedToday, 'Reached Ready today', 'cutlery'];
    }
    $widgetNames = $isAdmin
        ? ['recent' => 'Recent orders', 'activity' => 'Operations and activity']
        : ($isManager ? ['recent' => 'Latest orders', 'activity' => 'Order activity'] : ['recent' => 'Recent orders', 'payments' => 'Payment breakdown']);
    $activityLabels = [
        'order.created' => 'Order created',
        'order.status_changed' => 'Order status changed',
        'payment.completed' => 'Payment recorded',
    ];
@endphp
@isset($mobileOrders)
    @include('restaurant.partials.dashboard-mobile')
@endisset
<div class="dashboard dash-{{ $dashboardRole }}" data-dashboard="{{ $dashboardRole }}" data-staff="{{ auth()->id() }}">
    <header class="dash-heading">
        <div>
            <h1>{{ $isAdmin ? 'Business overview' : ($isManager ? 'Service overview' : 'Order desk') }}</h1>
            <p>{{ $isAdmin || $isManager ? $day->format('l, j F Y') : 'Take an order, record payment, or find a guest’s order.' }}</p>
        </div>
        <div class="dash-heading-actions">
            <div class="dash-customize">
                <button class="button button-secondary" type="button" popovertarget="dashboard-customize" aria-controls="dashboard-customize" aria-expanded="false"><x-restaurant-icon name="sliders" /> Customize</button>
                <div class="dash-customize-panel" id="dashboard-customize" popover data-widget-options>
                    <h2>Dashboard layout</h2><p>Preview the layout as you edit. Save to keep it for this account.</p>
                    @foreach($widgetNames as $id => $name)
                        <div class="dash-preferences-item" data-widget-choice="{{ $id }}">
                            <label><input type="checkbox" checked> {{ $name }}</label>
                            <button class="button button-quiet icon-button" type="button" data-widget-move="-1" aria-label="Move {{ $name }} up"><x-restaurant-icon name="chevron-up" /></button>
                            <button class="button button-quiet icon-button" type="button" data-widget-move="1" aria-label="Move {{ $name }} down"><x-restaurant-icon name="chevron-down" /></button>
                        </div>
                    @endforeach
                    <div class="dash-customize-actions">
                        <button class="button button-quiet" type="button" data-widget-reset>Reset layout</button>
                        <button class="button button-secondary" type="button" popovertarget="dashboard-customize" popovertargetaction="hide">Cancel</button>
                        <button class="button button-primary" type="button" data-widget-save>Save</button>
                    </div>
                </div>
            </div>
            @if($isAdmin)<a class="button button-primary" href="{{ route('restaurant.reports') }}"><x-restaurant-icon name="reports" /> View reports</a>
            @else<a class="button button-primary" href="{{ route('restaurant.orders', ['view' => 'create']) }}"><x-restaurant-icon name="plus" /> {{ $isManager ? 'Create Order' : 'Create order' }}</a>@endif
        </div>
    </header>
    <x-restaurant-errors />
    @include('restaurant.partials.dashboard-metrics')
    @if($isAdmin)
        <div class="dash-overview-grid">
            @php($rangeLabel = $periodStart->format('j M').' to '.$periodEnd->format('j M'))
            <section class="dash-panel dash-chart-panel" aria-labelledby="sales-heading">
                <div class="dash-panel-top">
                    <div><h2 id="sales-heading">Sales performance</h2><p>Paid order value · {{ $rangeLabel }}</p></div>
                    <form class="dashboard-chart-controls" method="GET" action="{{ route('dashboard') }}">
                        @if(request()->filled('day'))<input type="hidden" name="day" value="{{ $day->toDateString() }}">@endif
                        <div class="dash-period"><x-restaurant-icon name="calendar" :size="17" />
                            <select name="period" aria-label="Period for sales, best-selling items, and order volume" data-submit-change>
                                <option value="current">Last 7 days</option><option value="previous" @selected(request('period') === 'previous')>Previous 7 days</option>
                            </select>
                        </div>
                        <label class="analytics-mode-control"><span>Chart view</span><select name="chart" data-submit-change>
                            <option value="line">Line trend</option><option value="columns" @selected(request('chart') === 'columns')>Columns</option>
                        </select></label>
                        <noscript><button class="button button-secondary" type="submit">Apply</button></noscript>
                    </form>
                </div>
                @include('restaurant.partials.dashboard-series')
            </section>
            <section class="dash-panel dash-bestsellers"><div class="dash-panel-top"><div><h2>Best-selling items</h2><p>Paid orders · {{ $rangeLabel }}</p></div></div>
                @if($bestSellers->isEmpty())<p class="dash-empty">No paid items in this period.</p>
                @else<ol class="analytics-ranking">@foreach($bestSellers as $item)
                    <li><div class="analytics-rank-label"><strong>{{ $item->name }}</strong><data value="{{ $item->quantity }}">{{ $item->quantity }} sold</data></div>
                        <div class="analytics-rank-track" aria-hidden="true"><span style="--bar-share: {{ 100 * $item->quantity / max(1, $bestSellers->max('quantity')) }}%"></span></div>
                        <small>₱{{ number_format($item->revenue, 2) }} line revenue</small>
                    </li>
                @endforeach</ol>@endif
                <a class="button button-secondary" href="{{ route('restaurant.reports', ['section' => 'menu', 'from' => $periodStart->toDateString(), 'to' => $periodEnd->toDateString()]) }}"><x-restaurant-icon name="arrow-right" /> Open Reports</a>
            </section>
        </div>
    @elseif($isManager)
        <section class="dash-panel dash-pipeline" aria-label="Service queue">
            <div class="dash-panel-top"><div><h2>Service queue</h2><p>Active orders across all dates</p></div><a class="button button-secondary" href="{{ route('restaurant.orders') }}"><x-restaurant-icon name="arrow-right" /> Open orders</a></div>
            <div class="dash-service-queue">
                <div class="dash-lanes">
                    @foreach(\App\Models\Order::ACTIVE_STATUSES as $status)
                        <div class="dash-lane"><div class="dash-lane-top"><x-restaurant-status :name="$status" /><strong>{{ $activeStatuses[$status] ?? 0 }}</strong></div>
                            @forelse($queue->where('status', $status)->take(3) as $order)
                                <a class="dash-lane-order" data-order-preview href="{{ route('restaurant.orders', ['order' => $order->id]) }}" aria-label="View order {{ $order->order_number }} for {{ $order->customer_name ?: 'Walk-in' }}">
                                    <div><strong>{{ $order->order_number }}</strong><span>{{ $order->customer_name ?: 'Walk-in' }} · {{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</span></div>
                                    <span class="dash-lane-view">View order</span>
                                </a>
                            @empty<p class="dash-lane-empty">No orders at this stage.</p>@endforelse
                        </div>
                    @endforeach
                </div>
                <div class="dash-service-distribution"><h3>Order status for {{ $dayLabel }}</h3>
                    <p>{{ $orders }} {{ Str::plural('order', $orders) }} placed {{ $dayDescription }}</p>
                    @include('restaurant.partials.dashboard-share', [
                        'parts' => collect(['pending','preparing','ready','completed','cancelled'])->mapWithKeys(fn ($status) => [$status => $dailyStatuses[$status] ?? 0]),
                        'unit' => 'orders',
                    ])
                </div>
            </div>
        </section>
        <div class="dash-secondary-grid dash-manager-operations">
            <section class="dash-panel dash-menu-shortcut"><div class="dash-panel-top"><div><h2>Menu availability</h2><p>Current ordering catalog</p></div><a class="button button-secondary" href="{{ route('restaurant.menu') }}"><x-restaurant-icon name="arrow-right" /> Manage menu</a></div>
                <dl class="dash-management-counts dash-catalog-counts">
                    <div><dt><x-restaurant-status name="available" /></dt><dd>{{ $availableCount }}</dd></div>
                    <div><dt><x-restaurant-status name="unavailable" /></dt><dd>{{ $menuCount - $availableCount }}</dd></div>
                </dl>
                <div class="dash-service-links">
                    <div class="dash-service-heading"><h3 id="dash-service-shortcuts-title">Service shortcuts</h3></div>
                    <nav class="dash-shortcut-list" aria-labelledby="dash-service-shortcuts-title">
                        @foreach(['restaurant.tables' => ['Table Management', 'tables'], 'restaurant.users' => ['Staff Accounts', 'staff'], 'restaurant.categories' => ['Menu Categories', 'categories'], 'restaurant.reports' => ['Service Reports', 'reports'], 'restaurant.logs' => ['Activity Trail', 'activity']] as $route => [$name, $icon])
                            <a class="button button-secondary" href="{{ route($route) }}"><x-restaurant-icon :name="$icon" /> {{ $name }}</a>
                        @endforeach
                    </nav>
                </div>
            </section>
            @include('restaurant.partials.dashboard-payments')
        </div>
    @else
        @include('restaurant.partials.dashboard-metrics', ['metrics' => collect(['pending' => 'clock', 'preparing' => 'activity', 'ready' => 'check', 'completed' => 'orders'])->map(fn ($icon, $status) => [
            ucfirst($status), $status === 'completed' ? ($dailyStatuses[$status] ?? 0) : ($activeStatuses[$status] ?? 0), $status === 'completed' ? $placedSubtitle : 'Open orders · all dates', $icon,
        ])->values()])
        <div class="dash-cashier-top">
            @php($readyCount = $activeStatuses['ready'] ?? 0)
            <section class="dash-panel dash-hand-off"><div class="dash-panel-top"><div><h2>Ready to hand off</h2><p>{{ $readyCount }} {{ Str::plural('order', $readyCount) }} ready across all dates.</p></div><a class="button button-secondary" href="{{ route('restaurant.orders', ['status' => 'ready']) }}"><x-restaurant-icon name="search" /> Find an order</a></div>
                <div class="dash-hand-off-orders">@forelse($queue->where('status', 'ready')->take(3) as $order)
                    @include('restaurant.partials.dashboard-order-card', ['order' => $order])
                @empty<p class="dash-empty">No orders are ready to hand off.</p>@endforelse</div>
            </section>
            <section class="dash-panel dash-cashier-flow"><h2>Taking payment</h2><ol><li>Open the order and check the amount due.</li><li>Choose the payment method and record the confirmed transaction.</li><li>Check the saved result before moving on.</li></ol></section>
        </div>
    @endif
    <div class="dash-widgets" data-widgets>
        @php($recentHeading = $isManager ? 'Latest orders' : 'Recent orders')
        <section class="dash-panel dash-recent" data-widget="recent" aria-label="{{ $recentHeading }}">
            <div class="dash-panel-top"><div><h2>{{ $recentHeading }}</h2><p>Latest across Dine-in and Takeout</p></div>
                <a class="button button-secondary" href="{{ route('restaurant.orders') }}"><x-restaurant-icon name="arrow-right" /> View orders</a>
            </div>
            <div class="dash-table-wrap" role="region" aria-label="{{ $recentHeading }}" tabindex="0"><table class="dash-table restaurant-dashboard-orders">
                <caption class="sr-only">{{ $recentHeading }}</caption>
                <thead><tr><th scope="col">Order #</th><th scope="col">Customer</th><th scope="col">Cashier</th><th scope="col" class="dash-numeric">Total</th><th scope="col">Order status</th><th scope="col">Payment status</th><th scope="col" class="dash-order-action">Actions</th></tr></thead>
                <tbody>@forelse($recent as $order)
                    @php($orderUrl = route('restaurant.orders', ['order' => $order->id]))
                    <tr>
                        <th scope="row"><a class="dash-order-link" data-order-preview href="{{ $orderUrl }}">{{ $order->order_number }}</a><small>{{ \App\Services\RestaurantBusinessDay::local($order->ordered_at)->format('M j, Y, g:i A') }}</small></th>
                        <td>{{ $order->customer_name ?: 'Walk-in' }}<small>{{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</small></td>
                        <td>{{ $order->cashier?->name ?? 'Staff' }}</td>
                        <td class="dash-numeric">₱{{ number_format($order->total_amount, 2) }}</td>
                        <td><x-restaurant-status :name="$order->status" /></td>
                        <td><x-restaurant-status :name="$order->payment?->status ?? 'unpaid'" />
                            @if($order->payment?->status === 'paid')<small>{{ $order->payment->methodLabel() }}</small>@endif
                        </td>
                        <td class="dash-order-action"><a class="button button-quiet dash-view-order" data-order-preview href="{{ $orderUrl }}" aria-label="View order {{ $order->order_number }}">View order</a></td>
                    </tr>
                @empty<tr><td colspan="7"><p class="dash-empty">No orders yet. Create an order to start tracking service.</p></td></tr>@endforelse</tbody>
            </table></div>
            <div class="dash-table-mobile">
                @forelse($recent as $order)
                    @include('restaurant.partials.dashboard-order-card', ['order' => $order])
                @empty<p class="dash-empty">No orders yet. Create an order to start tracking service.</p>@endforelse
            </div>
        </section>
        @if($isAdmin)
            <div data-widget="activity">
                <div class="dash-secondary-grid dash-admin-support">
                    <section class="dash-panel dash-volume" aria-labelledby="volume-heading">
                        <div class="dash-panel-top"><div><h2 id="volume-heading">Order volume</h2><p>{{ $rangeLabel }} · {{ $series->sum('orders') }} orders placed</p></div><span class="dash-panel-icon" aria-hidden="true"><x-restaurant-icon name="orders" :size="19" /></span></div>
                        <div class="dash-volume-bars" role="list" aria-label="Orders per day">
                            @foreach($series as $point)
                                <div class="dash-volume-day" role="listitem"><strong>{{ $point['orders'] }}</strong><div class="dash-bar-track" aria-hidden="true"><i style="--bar-size: {{ 100 * $point['orders'] / max(1, $series->max('orders')) }}%"></i></div><span>{{ $point['label'] }}</span></div>
                            @endforeach
                        </div>
                    </section>
                    @include('restaurant.partials.dashboard-payments')
                </div>
                <div class="dash-secondary-grid dash-admin-support">
                    <section class="dash-panel dash-shortcuts"><div class="dash-panel-top"><div><h2>Administration</h2><p>Staff access and the ordering catalog</p></div></div>
                        <dl class="dash-management-counts"><div><dt>Staff accounts</dt><dd>{{ $staffCount }} <small>{{ $activeStaffCount }} active</small></dd></div><div><dt>Menu items</dt><dd>{{ $menuCount }} <small>{{ $availableCount }} available</small></dd></div></dl>
                        <nav class="dash-shortcut-list" aria-label="Administration shortcuts">
                            @foreach(['restaurant.users' => ['Staff Accounts', 'staff'], 'restaurant.menu' => ['Menu Items','menu'], 'restaurant.categories' => ['Menu Categories','categories'], 'restaurant.tables' => ['Table Management','tables']] as $route => [$name, $icon])
                                <a class="button button-secondary" href="{{ route($route) }}"><x-restaurant-icon :name="$icon" /> {{ $name }}</a>
                            @endforeach
                        </nav>
                    </section>
                    <section class="dash-panel dash-activity"><div class="dash-panel-top"><div><h2>Activity Trail</h2><p>Latest recorded staff actions</p></div><a class="button button-secondary" href="{{ route('restaurant.logs') }}"><x-restaurant-icon name="arrow-right" /> View activity</a></div>
                        @if($activities->isEmpty())
                            <p class="dash-empty">Order and payment actions will appear here as staff record them.</p>
                        @else
                            <ul class="dash-activity-list">
                                @foreach($activities as $entry)
                                    @php($reference = $activityOrderNumbers->get($entry->id))
                                    <li><span class="dash-panel-icon" aria-hidden="true"><x-restaurant-icon name="activity" :size="16" /></span>
                                        <div><strong>{{ $activityLabels[$entry->action] ?? ($entry->description ?: Str::headline($entry->action)) }}</strong>
                                            <p>{{ $entry->actor_name ?? $entry->user?->name ?? 'System' }}@if($activityOrders->has($reference)) · <a class="dash-order-link" data-order-preview href="{{ route('restaurant.orders', ['order' => $activityOrders[$reference]]) }}">{{ $reference }}</a>@endif</p>
                                        </div>
                                        <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($entry->created_at)->format('g:i A') }}</time>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                </div>
            </div>
        @elseif($isManager)
            <section class="dash-panel dash-activity" data-widget="activity">
                <div class="dash-panel-top"><div><h2>Recent service activity</h2><p>Latest orders placed {{ $dayDescription }}</p></div></div>
                @if($serviceActivity->isEmpty())
                    <p class="dash-empty">No orders placed {{ $dayDescription }}.</p>
                @else
                    <ul class="dash-activity-list">
                        @foreach($serviceActivity as $order)
                            <li><span class="dash-panel-icon" aria-hidden="true"><x-restaurant-icon name="orders" :size="16" /></span>
                                <div><a class="dash-order-link" data-order-preview href="{{ route('restaurant.orders', ['order' => $order->id]) }}">{{ $order->order_number }}</a>
                                    <p>{{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }} · {{ ucfirst($order->status) }}</p>
                                </div>
                                <time datetime="{{ $order->ordered_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($order->ordered_at)->format('g:i A') }}</time>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @else
            <div data-widget="payments">@include('restaurant.partials.dashboard-payments')</div>
        @endif
    </div>
</div>
@endsection
