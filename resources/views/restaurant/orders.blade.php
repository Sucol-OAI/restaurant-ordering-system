@section('title', 'Order Details')
@section('view', 'orders')

@section('contents')
@if(session('order_submission_key'))
    <span hidden data-saved-order-submission="{{ session('order_submission_key') }}"></span>
@endif
@php
    $filters = request()->except(['order', 'action', 'page']);
    $options = [
        'status' => ['Order status', ['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled']],
        'payment' => ['Payment status', ['paid' => 'Paid', 'unpaid' => 'Unpaid']],
        'method' => ['Payment method', \App\Domain\Payments\PaymentOption::labels()],
        'type' => ['Order type', ['dine_in' => 'Dine-in', 'takeout' => 'Takeout']],
    ];
    $activeFilters = collect($options)->map(fn ($option, $key) => $option[1][$filters[$key] ?? ''] ?? null)->filter();
    if (filled($filters['date'] ?? null)) {
        $activeFilters->push($filters['date']);
    }
@endphp
<section class="mod-workspace ov-workspace ov-list-workspace">
    <header class="mod-heading"><div><h1>Order Details</h1><p>Find orders and review preparation and payment status.</p></div>
        <a class="button button-primary" href="{{ route('restaurant.orders', ['view' => 'create']) }}"><x-restaurant-icon name="plus" /> Create Order</a>
    </header>
    @unless($selected)<x-restaurant-errors />@endunless
    @fragment('order-counts')
    <dl class="ov-order-counts" aria-label="All orders" data-order-counts>
        @foreach(['Total orders' => $counts->sum(), 'Pending' => $counts['pending'] ?? 0, 'Preparing' => $counts['preparing'] ?? 0, 'Completed' => $counts['completed'] ?? 0] as $label => $count)
            <div class="panel"><dt>{{ $label }}@unless($loop->first)<span class="ov-count-dot ov-count-{{ strtolower($label) }}" aria-hidden="true"></span>@endunless</dt><dd>{{ $count }}</dd></div>
        @endforeach
    </dl>
    @endfragment
    <div class="mod-surface">
        <form class="ov-list-toolbar" method="GET" action="{{ route('restaurant.orders') }}">
            <label class="mod-search"><x-restaurant-icon name="search" /><span class="sr-only">Find orders</span><input type="search" name="search" value="{{ request('search') }}" placeholder="Search orders, customers, or items" data-submit-search></label>
            <label class="mod-filter-field ov-sort"><span class="sr-only">Sort by</span><select name="sort" data-submit-change>
                @foreach(['recent' => 'Newest first', 'oldest' => 'Oldest first', 'total' => 'Highest total'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('sort', 'recent') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <details class="mod-filter-toggle"><summary><x-restaurant-icon name="filter" /> Filters @if($activeFilters->isNotEmpty())<span class="ov-filter-count">{{ $activeFilters->count() }}</span>@endif</summary>
                <div class="mod-filter-controls">
                    @foreach($options as $key => [$label, $choices])
                        <x-restaurant-filter :name="$key" :label="$label" :options="$choices" />
                    @endforeach
                    <label class="mod-filter-field"><span>Order date</span><input name="date" type="date" value="{{ request('date') }}"></label>
                    <button class="button button-primary" type="submit">Apply filters</button>
                </div>
            </details>
            <a class="button button-secondary" href="{{ route('restaurant.orders') }}" aria-label="Clear filters" data-ov-clear><span>Clear<span class="ov-clear-descriptor"> filters</span></span></a>
        </form>
        @if($activeFilters->isNotEmpty())<p class="ov-applied-filters">{{ $activeFilters->implode(' · ') }}</p>@endif
        <div class="ov-list-controls">
            <div class="ov-quick-status" aria-label="Order status">
                @foreach(['' => 'All orders', 'pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $status => $label)
                    <a class="button {{ request('status', '') === $status ? 'button-primary' : 'button-secondary' }}" href="{{ route('restaurant.orders', [...$filters, 'status' => $status ?: null]) }}"
                        @if(request('status', '') === $status) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <div class="ov-list-meta">@fragment('order-summary')<p role="status" data-order-summary>@if($orders->isEmpty()) {{ $counts->sum() ? '0 matching orders' : '0 orders' }} @else {{ $orders->firstItem() }}–{{ $orders->lastItem() }} of {{ $orders->total() }} {{ Str::plural('order', $orders->total()) }} @endif</p>@endfragment
                <a class="button button-quiet ov-refresh" href="{{ route('restaurant.orders', request()->except(['order', 'action'])) }}" aria-label="Refresh orders" data-order-refresh><x-restaurant-icon name="refresh" /> <span>Refresh</span></a>
            </div>
        </div>
        <div data-order-results>
            <div class="ov-skeleton" aria-hidden="true" data-order-loading hidden><span></span><span></span><span></span><span></span></div>
            @fragment('order-records')
            <div data-order-records>
        @if($orders->isNotEmpty())
        <table class="ov-orders-list" role="table" aria-label="Order records">
            <colgroup><col class="ov-col-id"><col class="ov-col-guest"><col><col class="ov-col-status"><col class="ov-col-payment"><col class="ov-col-total"><col class="ov-col-actions"></colgroup>
            <thead role="rowgroup"><tr role="row"><th scope="col">Order no.</th><th scope="col">Customer / Type</th><th scope="col">Menu items</th><th scope="col">Order status</th><th scope="col">Payment status</th><th scope="col">Total</th><th scope="col">Actions</th></tr></thead>
            <tbody role="rowgroup">
                @foreach($orders as $order)
                    <tr class="ov-hybrid-record" role="row" data-sync-key="{{ $order->id }}">
                        <th class="ov-record-id" scope="row" role="rowheader"><a class="dash-order-link" data-order-preview href="{{ route('restaurant.orders', [...$filters, 'page' => request('page'), 'order' => $order->id]) }}">{{ $order->order_number }}</a><time datetime="{{ $order->ordered_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($order->ordered_at)->format('M j, Y, g:i A') }}</time></th>
                        <td class="ov-record-guest" role="cell"><strong>{{ $order->customer_name ?: 'Walk-in' }}</strong><div class="ov-customer-context">
                            <span>{{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</span>@if($order->order_type === 'dine_in')<span data-ov-record-table>{{ $order->table_label ?? 'Table not recorded' }}</span>@endif
                        </div></td>
                        <td class="ov-record-items" role="cell"><span class="ov-cell-label" aria-hidden="true">Menu items</span><ul class="ov-item-summary">
                            @foreach($order->items->take(2) as $line)<li><span class="ov-item-quantity">{{ $line->quantity }} ×</span><span>{{ $line->displayName() }}@if($line->variant_label)<small> · {{ $line->variant_label }}</small>@endif</span></li>@endforeach
                        </ul>@if($order->items->count() > 2)<small class="ov-more-items">+{{ $order->items->count() - 2 }} more</small>@endif</td>
                        <td class="ov-record-status" role="cell"><span class="ov-cell-label" aria-hidden="true">Order status</span><x-restaurant-status :name="$order->status" /></td>
                        <td class="ov-record-payment" role="cell"><span class="ov-cell-label" aria-hidden="true">Payment status</span>@if($order->payment)<span class="ov-payment-type">{{ $order->payment->methodLabel() }}@if($order->payment->card_network) · {{ $order->payment->card_network }}@endif</span>@endif<x-restaurant-status :name="$order->payment?->status ?? 'unpaid'" /></td>
                        <td class="ov-record-total" role="cell"><span class="ov-cell-label" aria-hidden="true">Total</span><strong>₱{{ number_format($order->total_amount, 2) }}</strong></td>
                        <td class="ov-record-actions" role="cell">
                            <x-restaurant-actions :id="'order-actions-'.$order->id" :label="$order->order_number" trigger-class="ov-action-trigger">
                                <a class="record-menu-item" data-order-preview href="{{ route('restaurant.orders', [...$filters, 'page' => request('page'), 'order' => $order->id]) }}"><x-restaurant-icon name="orders" /> View Order</a>
                                @if(!$order->payment && $order->status !== 'cancelled')
                                    <a class="record-menu-item" href="{{ route('restaurant.orders', [...$filters, 'order' => $order->id, 'action' => 'pay']) }}"><x-restaurant-icon name="wallet" /> Record Payment</a>
                                @elseif($order->payment?->status === 'paid')
                                    <button class="record-menu-item" type="button" data-receipt-print-url="{{ route('restaurant.orders.receipt', $order) }}" data-receipt-order-id="{{ $order->id }}" disabled><x-restaurant-icon name="print" /> Print Receipt</button>
                                    <p class="receipt-print-status" data-receipt-print-status role="status" aria-atomic="true"></p>
                                @endif
                            </x-restaurant-actions>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-restaurant-pagination :records="$orders" label="orders" page-indicator />
        @else
            <div class="mod-empty ov-empty">
                <x-restaurant-icon :name="$counts->sum() ? 'search' : 'orders'" />
                <h2>{{ $counts->sum() ? 'No matching orders' : 'No orders yet' }}</h2>
                <p>{{ $counts->sum() ? 'Try another search or clear the filters.' : 'Create an order to start tracking service.' }}</p>
                @if($counts->sum())<a class="button button-secondary" href="{{ route('restaurant.orders') }}">Clear filters</a>
                @else<a class="button button-primary" href="{{ route('restaurant.orders', ['view' => 'create']) }}">Create Order</a>@endif
            </div>
        @endif
            </div>
            @endfragment
        </div>
    </div>
</section>

@if($selected)
    @include('restaurant.partials.order-dialog', ['order' => $selected, 'availableStatuses' => $service->nextStatuses($selected, auth()->user())])
@endif
@endsection
@includeWhen(request()->header('X-Workspace-Scope') !== 'orders', 'layouts.restaurant')
