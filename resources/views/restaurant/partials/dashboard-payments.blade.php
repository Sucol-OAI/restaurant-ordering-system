@php
    $cash = $payments->where('payment_method', 'cash');
    $gcash = $payments->where('payment_method', 'gcash');
@endphp
<section class="dash-panel dash-payments" aria-label="Payments recorded {{ $dayDescription }}">
    <div class="dash-panel-top"><div><h2>Payments recorded</h2><p>Paid {{ $dayDescription }}</p></div><span class="dash-panel-icon" aria-hidden="true"><x-restaurant-icon name="wallet" /></span></div>
    <dl class="dash-payment-totals" aria-label="Tender and change"><div><dt>Gross amount received</dt><dd>₱{{ number_format($payments->sum('amount_received'), 2) }}</dd></div>
        <div><dt>Cash change</dt><dd>₱{{ number_format($payments->sum('change_amount'), 2) }}</dd></div></dl>
    <div class="dash-payment-content">
        <dl class="dash-payment-list" aria-label="Paid order value by method">
            <div><dt><x-restaurant-icon name="banknote" /> Cash sales</dt><dd>₱{{ number_format($cash->sum('order.total_amount'), 2) }}</dd></div>
            <div><dt><x-restaurant-icon name="wallet" /> GCash sales</dt><dd>₱{{ number_format($gcash->sum('order.total_amount'), 2) }}</dd></div>
        </dl>
        <div class="analytics-payment-mix">
            <h3>Payment mix by count</h3>
            @include('restaurant.partials.dashboard-share', ['parts' => collect(['cash' => $cash->count(), 'gcash' => $gcash->count()]), 'unit' => 'paid'])
        </div>
    </div>
</section>
