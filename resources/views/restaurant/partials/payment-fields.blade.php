@php
    $preparation = $preparation ?? false;
    $paymentMethod = old('payment_method', $paymentValues['payment_method'] ?? ($preparation ? '' : 'cash'));
@endphp
<div class="ov-payment-form" data-payment-fields>
    @if($preparation)
        <label class="ov-field"><span>Payment method</span><select name="payment_method">
            <option value="">Decide after creation</option>
            <option value="cash" @selected($paymentMethod === 'cash')>Cash</option>
            <option value="gcash" @selected($paymentMethod === 'gcash')>GCash</option>
        </select></label>
    @else
        <dl class="ov-payment-summary">
            <div><dt>Amount due</dt><dd class="ov-due-amount" data-payment-due data-due="{{ $order->total_amount }}">₱{{ number_format($order->total_amount, 2) }}</dd></div>
            <div><dt>Payment status</dt><dd><x-restaurant-status name="unpaid" /></dd></div>
        </dl>
        <fieldset class="ov-choice-group"><legend>Payment method</legend><div class="ov-choices">
            <label><input type="radio" name="payment_method" value="cash" @checked($paymentMethod === 'cash') required> Cash</label>
            <label><input type="radio" name="payment_method" value="gcash" @checked($paymentMethod === 'gcash')> GCash</label>
            </div>
        </fieldset>
    @endif
    <div class="ov-create-section ov-embedded" data-payment-values>
        <label class="ov-field"><span data-payment-amount-label>{{ $preparation ? 'Amount received' : ($paymentMethod === 'gcash' ? 'GCash amount received' : 'Cash received') }} (₱)</span><input name="amount_received" type="number" min="0.01" step="0.01" inputmode="decimal" value="{{ old('amount_received', $paymentValues['amount_received'] ?? '') }}" @required(!$preparation)></label>
        <label class="ov-field" data-payment-reference><span>GCash reference number</span><input name="reference_number" maxlength="100" value="{{ old('reference_number', $paymentValues['reference_number'] ?? '') }}"></label>
        <dl class="{{ $preparation ? 'ov-payment-summary' : 'ov-info-list ov-fact-list' }}" data-payment-summary>
            @if($preparation)<div><dt>Amount due</dt><dd data-payment-due data-due="0">₱0.00</dd></div>@endif
            <div data-payment-cash><dt>Change</dt><dd data-payment-change>—</dd></div>
        </dl>
        @unless($preparation)<p class="muted" data-payment-hint>Cash received must cover the amount due.</p>@endunless
    </div>
</div>
