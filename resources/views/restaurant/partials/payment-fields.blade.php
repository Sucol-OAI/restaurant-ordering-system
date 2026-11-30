@php
    $preparation = $preparation ?? false;
    $defaultMethod = $preparation ? '' : 'cash';
    $paymentMethod = old('payment_method', $paymentValues['payment_method'] ?? $defaultMethod);
    $option = \App\Domain\Payments\PaymentOption::tryFrom(is_string($paymentMethod) ? $paymentMethod : '');
    if (! in_array($option, \App\Domain\Payments\PaymentOption::checkoutCases(), true)) {
        $paymentMethod = $defaultMethod;
        $option = \App\Domain\Payments\PaymentOption::tryFrom($defaultMethod);
    }
    $cash = $option === \App\Domain\Payments\PaymentOption::Cash;
    $card = $option?->isCard() ?? false;
    $qr = $option?->usesLocalQr() ?? false;
@endphp
<div class="ov-payment-form" data-payment-fields @if($preparation) data-payment-preparation @endif>
    @unless($preparation)
        <dl class="ov-payment-summary">
            <div><dt>Amount due</dt><dd class="ov-due-amount" data-payment-due data-due="{{ $order->total_amount }}">₱{{ number_format($order->total_amount, 2) }}</dd></div>
            <div><dt>Payment status</dt><dd><x-restaurant-status name="unpaid" /></dd></div>
        </dl>
    @endunless
    <label class="ov-field">
        <span>Payment method</span>
        <select name="payment_method" @required(!$preparation)>
            @if($preparation)<option value="">Decide after creation</option>@endif
            @foreach(\App\Domain\Payments\PaymentOption::groups() as $group => $methods)
                <optgroup label="{{ $group }}">
                    @foreach($methods as $method)
                        <option value="{{ $method->value }}" data-kind="{{ $method->isCard() ? 'card' : ($method->usesLocalQr() ? 'qr' : 'cash') }}" @selected($paymentMethod === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </label>
    @if($preparation)
        <p class="muted" data-order-qr-note @unless($qr) hidden @endunless>The order QR will appear after the order is created.</p>
    @else
        <section class="ov-qr-ph" data-order-qr data-order-id="{{ $order->id }}" @unless($qr) hidden @endunless aria-labelledby="order-qr-title">
            <p class="ov-qr-ph-total" id="order-qr-title"><span data-order-qr-method>{{ $option?->label() }}</span> · <strong>₱{{ number_format($order->total_amount, 2) }}</strong></p>
            <figure data-order-qr-figure hidden>
                <canvas data-order-qr-code role="img" aria-label="Scannable QR code containing the order details"></canvas>
                <figcaption>Scan with a phone camera to view the order ID, amount, and payment method.</figcaption>
            </figure>
            <p class="muted">This code shares order details only. Receive the payment separately and verify that the funds arrived.</p>
            <label class="ov-qr-ph-confirm">
                <input type="checkbox" name="qr_receipt_confirmed" value="1" @disabled(!$qr) @required($qr) @checked(old('qr_receipt_confirmed'))>
                <span>I verified that the full amount was received.</span>
            </label>
            <p class="mod-field-error" data-order-qr-status role="alert" hidden></p>
        </section>
        <p class="ov-payment-status" data-payment-status role="status" aria-atomic="true"></p>
        <a class="button button-secondary" data-payment-order-link href="{{ route('restaurant.orders', ['order' => $order->id]) }}" hidden>Open order</a>
    @endif
    <div class="ov-create-section ov-embedded" data-payment-values @if(!$option || $qr) hidden @endif>
        <label class="ov-field"><span data-payment-amount-label>{{ $cash ? 'Cash received' : 'Amount received' }} (₱)</span>
            <input name="amount_received" type="number" min="0.01" step="0.01" inputmode="decimal" value="{{ old('amount_received', $paymentValues['amount_received'] ?? '') }}" @disabled($qr) @required(!$preparation && !$qr)>
        </label>
        <div class="ov-payment-card-fields" data-payment-card @if(!$card) hidden @endif>
            <label class="ov-field"><span>Issuing bank</span>
                <select name="card_network" data-card-method="{{ $card ? $paymentMethod : '' }}" data-card-banks='@json(\App\Domain\Payments\PaymentOption::cardBanks())' @disabled(!$card) @required($card && !$preparation)>
                    <option value="">Select issuing bank</option>
                    @foreach($option?->banks() ?? [] as $bank)
                        <option value="{{ $bank }}" @selected(old('card_network', $paymentValues['card_network'] ?? '') === $bank)>{{ $bank }}</option>
                    @endforeach
                </select>
            </label>
            <label class="ov-field"><span>Last four digits <small class="muted">(optional)</small></span>
                <input name="card_last_four" inputmode="numeric" autocomplete="off" maxlength="4" pattern="[0-9]{4}" value="{{ old('card_last_four', $paymentValues['card_last_four'] ?? '') }}" @disabled(!$card)>
            </label>
        </div>
        <label class="ov-field" data-payment-reference @unless($card) hidden @endunless><span>Terminal approval or transaction reference</span>
            <input name="reference_number" maxlength="100" value="{{ old('reference_number', $paymentValues['reference_number'] ?? '') }}" @disabled(!$card) @required($card && !$preparation)>
        </label>
        <dl class="{{ $preparation ? 'ov-payment-summary' : 'ov-info-list ov-fact-list' }}" data-payment-summary>
            @if($preparation)<div><dt>Amount due</dt><dd data-payment-due data-due="0">₱0.00</dd></div>@endif
            <div data-payment-cash @if(!$cash) hidden @endif><dt>Change</dt><dd data-payment-change aria-live="polite">—</dd></div>
        </dl>
        @unless($preparation)
            <p class="muted" data-payment-hint>Cash received must cover the amount due.</p>
        @endunless
    </div>
</div>
