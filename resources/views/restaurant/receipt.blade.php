@php
    $number = str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT);
    $restaurant = config('receipt');
    $paidAt = \App\Services\RestaurantBusinessDay::local($payment->paid_at ?? $order->ordered_at);
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('layouts.terminal-session')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt R-{{ $number }} · {{ $restaurant['name'] }}</title>
    <link rel="stylesheet" href="{{ asset('restaurant-ui/typography.css') }}">
    <link rel="stylesheet" href="{{ asset('restaurant-ui/receipt.css') }}">
    <script src="{{ asset('restaurant-ui/receipt.js') }}" defer></script>
</head>
<body>
    <div class="receipt-actions">
        <a href="{{ route('restaurant.orders', ['order' => $order->id]) }}">Back to order</a>
        <button type="button" data-receipt-print hidden>Print Receipt</button>
    </div>
    <main class="receipt" aria-label="Payment receipt">
        <header class="receipt-header">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M3 3v5a3 3 0 0 0 3 3h2a3 3 0 0 0 3-3V3M7 3v18M17 21V3a4 4 0 0 0-4 4v5h4"/>
            </svg>
            <h1>{{ $restaurant['name'] }}</h1>
            @foreach(['address', 'phone', 'website'] as $detail)
                @if(filled($restaurant[$detail]))<p>{{ $restaurant[$detail] }}</p>@endif
            @endforeach
        </header>

        <section class="receipt-section">
            <p class="receipt-time"><time datetime="{{ $paidAt->toIso8601String() }}">{{ $paidAt->format('d/m/Y H:i') }}</time></p>
            <dl class="receipt-values">
                <div><dt>Receipt</dt><dd>R-{{ $number }}</dd></div>
                <div><dt>Order</dt><dd>{{ $order->order_number }}</dd></div>
                <div><dt>Order type</dt><dd>{{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</dd></div>
                @if($order->table_label)<div><dt>Table</dt><dd>{{ $order->table_label }}</dd></div>@endif
                <div><dt>Handled by</dt><dd>{{ $order->cashier?->name ?? 'Staff' }}</dd></div>
                @if($order->customer_name)<div><dt>Customer</dt><dd>{{ $order->customer_name }}</dd></div>@endif
            </dl>
        </section>

        <section class="receipt-section">
            <table aria-label="Itemized order" class="receipt-items">
                <thead><tr><th scope="col">Qty / Item</th><th scope="col">Amount</th></tr></thead>
                <tbody>
                    @foreach($order->items as $line)
                        <tr>
                            <th scope="row">{{ $line->quantity }} × {{ $line->displayName() }}
                                @if($line->variant_label)<span>{{ $line->variant_label }}</span>@endif
                                @if($line->quantity > 1)<span>₱{{ number_format($line->unit_price, 2) }} each</span>@endif
                            </th>
                            <td>₱{{ number_format($line->subtotal, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="receipt-section">
            <dl class="receipt-values">
                <div><dt>Subtotal</dt><dd>₱{{ number_format($order->subtotal, 2) }}</dd></div>
                @if($order->discount_amount > 0)<div><dt>Discount</dt><dd>−₱{{ number_format($order->discount_amount, 2) }}</dd></div>@endif
                <div class="receipt-total"><dt>Total</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div>
            </dl>
        </section>

        <section class="receipt-section">
            <dl class="receipt-values">
                <div><dt>Method</dt><dd>{{ $payment->methodLabel() }}</dd></div>
                @if($payment->card_network)<div><dt>{{ $payment->cardProviderLabel() }}</dt><dd>{{ $payment->card_network }}</dd></div>@endif
                @if($payment->card_last_four)<div><dt>Card</dt><dd>•••• {{ $payment->card_last_four }}</dd></div>@endif
                @if($payment->reference_number)<div><dt>Reference</dt><dd>{{ $payment->reference_number }}</dd></div>@endif
                <div><dt>Amount received</dt><dd>₱{{ number_format($payment->amount_received, 2) }}</dd></div>
                <div><dt>Change</dt><dd>₱{{ number_format($payment->change_amount, 2) }}</dd></div>
                <div><dt>Payment status</dt><dd>{{ $payment->status === 'refunded' ? 'Refunded' : 'Paid' }}</dd></div>
                @if($payment->refunded_at)<div><dt>Amount refunded</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div>@endif
                @if($order->status === 'cancelled')<div><dt>Order status</dt><dd>Cancelled</dd></div>@endif
            </dl>
        </section>
        <footer class="receipt-footer">
            <p>{{ $restaurant['footer'] }}</p>
            @include('restaurant.partials.receipt-barcode', ['number' => $number])
        </footer>
    </main>
</body>
</html>
