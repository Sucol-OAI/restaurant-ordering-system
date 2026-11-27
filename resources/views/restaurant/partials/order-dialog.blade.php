@php
    $canPay = !$order->payment && $order->status !== 'cancelled';
    $showPayment = $canPay && (request()->query('action') === 'pay' || old('payment_method') || $errors->has('payment'));
    $returnUrl = route('restaurant.orders', request()->except(['order', 'action']));
@endphp

<x-restaurant-dialog id="order-record" :title="$order->order_number" :caption="'View order · '.\App\Services\RestaurantBusinessDay::local($order->ordered_at)->format('M j, Y, g:i A')" width="wide" :reopen="!$showPayment" :data-dialog-return="$returnUrl">
    <div class="ov-record-dialog">
        @unless($showPayment)<x-restaurant-errors />@endunless
        @if(session('success'))<p class="ov-record-message" role="status"><x-restaurant-icon name="check" :size="17" /> <span>{{ session('success') }}</span></p>@endif
        <dl class="ov-record-overview" aria-label="Order summary">
            <div class="ov-record-amount"><dt>Order total</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div>
            <div><dt>Order status</dt><dd><x-restaurant-status :name="$order->status" /></dd></div>
            <div><dt>Payment status</dt><dd><x-restaurant-status :name="$order->payment?->status ?? 'unpaid'" />
                @if($order->payment)<span>{{ $order->payment->payment_method === 'gcash' ? 'GCash' : 'Cash' }}</span>@endif
            </dd></div>
        </dl>
        <div class="ov-record-facts">
            <section class="ov-record-section"><h3>Order information</h3><dl class="ov-info-list ov-fact-list">
                <div><dt>Customer</dt><dd>{{ $order->customer_name ?: 'Walk-in' }}</dd></div>
                <div><dt>Order type</dt><dd>{{ $order->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</dd></div>
                @if($order->order_type === 'dine_in')<div><dt>Table assignment</dt><dd>{{ $order->table_label ?? 'Table not recorded' }}</dd></div>@endif
                <div><dt>Handled by</dt><dd>{{ $order->cashier->name }}</dd></div>
            </dl></section>
            <section class="ov-record-section"><h3>Payment details</h3>
                @if($order->payment)
                    <dl class="ov-info-list ov-fact-list">
                        <div><dt>Amount received</dt><dd>₱{{ number_format($order->payment->amount_received, 2) }}</dd></div>
                        @if($order->payment->payment_method === 'cash')
                            <div><dt>Change</dt><dd>₱{{ number_format($order->payment->change_amount, 2) }}</dd></div>
                        @else
                            <div><dt>GCash reference</dt><dd>{{ $order->payment->reference_number ?: '—' }}</dd></div>
                        @endif
                        @if($order->payment->paid_at)<div><dt>Recorded</dt><dd><time datetime="{{ $order->payment->paid_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($order->payment->paid_at)->format('M j, Y, g:i A') }}</time></dd></div>@endif
                    </dl>
                    @if($order->status === 'cancelled')<p class="muted">Payment remains recorded after cancellation.</p>@endif
                @elseif($order->status === 'cancelled')
                    <p class="muted">No payment was recorded before cancellation.</p>
                @else<dl class="ov-info-list ov-fact-list"><div><dt>Amount due</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div></dl>@endif
            </section>
        </div>
        <section class="ov-record-section ov-record-lines"><h3>Menu items</h3>
            <table class="ov-line-table" role="table" aria-label="Saved menu items"><thead role="rowgroup"><tr role="row"><th scope="col">Item</th><th scope="col">Qty</th><th scope="col">Unit price</th><th scope="col">Line total</th></tr></thead>
            <tbody role="rowgroup">@foreach($order->items as $line)
                <tr role="row">
                    <th scope="row" role="rowheader"><strong>{{ $line->displayName() }}</strong>@if($line->variant_label) <span class="ov-variant-tag">{{ $line->variant_label }}</span>@endif
                        @if($line->instructions)<small><strong>Item instructions</strong> {{ $line->instructions }}</small>@endif
                    </th>
                    <td role="cell"><span class="ov-line-label" aria-hidden="true">Qty</span>{{ $line->quantity }}</td>
                    <td role="cell"><span class="ov-line-label" aria-hidden="true">Unit price</span>₱{{ number_format($line->unit_price, 2) }}</td>
                    <td role="cell"><span class="ov-line-label" aria-hidden="true">Line total</span><strong>₱{{ number_format($line->subtotal, 2) }}</strong></td>
                </tr>
            @endforeach</tbody></table>
            <dl class="ov-info-list ov-line-totals">
                <div><dt>Subtotal</dt><dd>₱{{ number_format($order->subtotal, 2) }}</dd></div>
                <div><dt>Discount</dt><dd>₱{{ number_format($order->discount_amount, 2) }}</dd></div>
                <div class="ov-order-grand-total"><dt>Order total</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div>
            </dl>
        </section>
        <div class="ov-record-context">
            <section class="ov-record-section"><h3>Order notes</h3><p class="muted">{{ $order->notes ?: 'No order notes.' }}</p></section>
            @if(isset($history))
                <section class="ov-record-section"><h3>Status history</h3><ol class="ov-history">
                    @foreach($history as $entry)<li><div><x-restaurant-status :name="$entry['status']" /><time datetime="{{ $entry['at']->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($entry['at'])->format('M j, Y, g:i A') }}</time></div>
                        <p>{{ $entry['actor'] ? $entry['actor'].' · ' : '' }}{{ $entry['detail'] }}</p></li>@endforeach
                </ol></section>
            @endif
        </div>
    </div>
    <x-slot:footer>
        @if(in_array('cancelled', $availableStatuses, true))
            <button class="button button-danger ov-cancel-order" type="button" data-dialog-open="cancel-order" data-dialog-replace>Cancel order</button>
        @endif
        <a class="button button-secondary" href="{{ $returnUrl }}" data-order-close>Close</a>
        @foreach(array_diff($availableStatuses, ['cancelled']) as $status)
            <form method="POST" action="{{ route('restaurant.orders.update', $order) }}">@csrf @method('PATCH')
                <input type="hidden" name="expected_status" value="{{ $order->status }}">
                <button class="button button-primary" type="submit" name="status" value="{{ $status }}">{{ ['preparing' => 'Start Preparing', 'ready' => 'Mark Ready', 'completed' => 'Complete Order'][$status] }}</button>
            </form>
        @endforeach
        @if($canPay)
            <a class="button button-primary" href="{{ route('restaurant.orders', [...request()->except('action'), 'order' => $order->id, 'action' => 'pay']) }}">Record Payment</a>
        @endif
    </x-slot:footer>
</x-restaurant-dialog>

@if($canPay)
    @php($paymentReturnUrl = route('restaurant.orders', request()->except('action')))
    <x-restaurant-dialog id="order-payment" title="Record Payment" :caption="$order->order_number" :reopen="$showPayment" :data-dialog-return="$paymentReturnUrl">
        <x-restaurant-errors />
        <form id="record-payment-form" method="POST" action="{{ route('restaurant.orders.pay', $order) }}">
            @csrf
            @include('restaurant.partials.payment-fields', ['paymentValues' => session('prepared_payment', [])])
        </form>
        <x-slot:footer>
            <a class="button button-secondary" href="{{ $paymentReturnUrl }}">Cancel</a>
            <button class="button button-primary" type="submit" form="record-payment-form">Record Payment</button>
        </x-slot:footer>
    </x-restaurant-dialog>
@endif

@if(in_array('cancelled', $availableStatuses, true))
    <x-restaurant-confirmation id="cancel-order" title="Cancel order?" :subject="$order->order_number" cancel="Keep order">
        This order will be marked Cancelled. @if($order->payment)The recorded payment remains in the payment history.@endif
        <x-slot:controls>
            <form method="POST" action="{{ route('restaurant.orders.update', $order) }}">@csrf @method('PATCH')
                <input type="hidden" name="expected_status" value="{{ $order->status }}">
                <input type="hidden" name="expected_payment_status" value="{{ $order->paymentState() }}">
                <button class="button button-danger" type="submit" name="status" value="cancelled">Cancel order</button>
            </form>
        </x-slot:controls>
    </x-restaurant-confirmation>
@endif
