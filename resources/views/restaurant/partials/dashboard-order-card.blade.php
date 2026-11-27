@php($orderUrl = route('restaurant.orders', ['order' => $order->id]))
<article class="dash-order-card">
    <div class="dash-order-top"><a class="dash-order-link" data-order-preview href="{{ $orderUrl }}">{{ $order->order_number }}</a><x-restaurant-status :name="$order->status" /></div>
    <div class="dash-order-info"><span>{{ $order->customer_name ?: 'Walk-in' }} · {{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</span><strong>₱{{ number_format($order->total_amount, 2) }}</strong></div>
    <div class="dash-order-meta"><small>Cashier · {{ $order->cashier?->name ?? 'Staff' }}</small><x-restaurant-status :name="$order->payment?->status ?? 'unpaid'" /></div>
    <div class="dash-order-foot"><small>{{ \App\Services\RestaurantBusinessDay::local($order->ordered_at)->format('M j, Y, g:i A') }}{{ $order->payment?->status === 'paid' ? ' · '.($order->payment->payment_method === 'gcash' ? 'GCash' : 'Cash') : '' }}</small>
        <a class="button button-quiet dash-view-order" data-order-preview href="{{ $orderUrl }}" aria-label="View order {{ $order->order_number }}">View order</a></div>
</article>
