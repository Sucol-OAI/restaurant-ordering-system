<div class="dashboard dash-mobile restaurant-mobile-cashier">
    <header class="dash-heading">
        <div><h1>Order desk</h1><p>@if($isToday)Today · @endif{{ $day->format('M j, Y') }}</p></div>
        <a class="button button-primary" href="{{ route('restaurant.orders', ['view' => 'create']) }}"><x-restaurant-icon name="plus" /> New order</a>
    </header>
    <x-restaurant-errors />
    @include('restaurant.partials.dashboard-metrics')
    <section class="dash-mobile-list" id="mobile-order-finder" aria-labelledby="mobile-order-finder-title">
        <div class="dash-panel-top"><div><h2 id="mobile-order-finder-title">Find an order</h2><p>Search by order number or guest.</p></div></div>
        <form method="GET" action="{{ route('dashboard') }}" data-mobile-order-search>
            <button class="dash-sr" type="submit" name="status" value="{{ request('status') ?? '' }}" tabindex="-1">Search orders</button>
            <label class="dash-search"><x-restaurant-icon name="search" /><span class="dash-sr">Search orders</span>
                <input type="search" name="search" autocomplete="off" maxlength="120" placeholder="Search orders" value="{{ request('search') }}">
            </label>
            <div class="dash-filter-row" aria-label="Filter orders by status">
                @foreach(['' => 'All', 'pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $status => $label)
                    <button type="submit" name="status" value="{{ $status }}" aria-pressed="{{ (request('status') ?? '') === $status ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </form>
        <div class="dash-sr" role="status" data-mobile-order-count>{{ $mobileOrders->total() }} {{ Str::plural('order', $mobileOrders->total()) }} found</div>
        <div class="dash-mobile-orders" data-mobile-order-results>
            @forelse($mobileOrders as $order)
                @include('restaurant.partials.dashboard-order-card', ['order' => $order])
            @empty
                <p class="dash-empty">No orders match this search.</p>
            @endforelse
            <x-restaurant-pagination :records="$mobileOrders" label="orders" />
        </div>
    </section>
</div>
