@php
    $byMethod = $payments->groupBy('payment_method');
    $methods = collect(\App\Domain\Payments\PaymentOption::labels())
        ->filter(fn ($label, $method) => in_array($method, ['cash', 'gcash'], true) || $byMethod->has($method));
@endphp
<section class="dash-panel dash-payments" aria-label="Payments recorded {{ $dayDescription }}">
    <div class="dash-panel-top"><div><h2>Payments recorded</h2><p>Paid {{ $dayDescription }}</p></div><span class="dash-panel-icon" aria-hidden="true"><x-restaurant-icon name="wallet" /></span></div>
    <dl class="dash-payment-totals" aria-label="Tender and change"><div><dt>Gross amount received</dt><dd>₱{{ number_format($payments->sum('amount_received'), 2) }}</dd></div>
        <div><dt>Cash change</dt><dd>₱{{ number_format($payments->sum('change_amount'), 2) }}</dd></div></dl>
    <div class="dash-payment-content">
        <dl class="dash-payment-list" aria-label="Paid order value by method">
            @foreach($methods as $method => $label)
                <div><dt><x-restaurant-icon :name="$method === 'cash' ? 'banknote' : 'wallet'" /> {{ $label }} sales</dt><dd>₱{{ number_format($byMethod->get($method, collect())->sum('order.total_amount'), 2) }}</dd></div>
            @endforeach
        </dl>
        <div class="analytics-payment-mix">
            <h3>Payment mix by count</h3>
            @include('restaurant.partials.dashboard-share', ['parts' => $methods->map(fn ($label, $method) => $byMethod->get($method, collect())->count()), 'unit' => 'paid'])
        </div>
    </div>
</section>
