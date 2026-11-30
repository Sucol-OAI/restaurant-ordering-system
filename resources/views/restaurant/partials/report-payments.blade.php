<section class="report-tab-panel" id="report-panel-payments" @unless($printing) role="tabpanel" aria-labelledby="report-tab-payments" tabindex="0" @if($section !== 'payments') hidden @endif @endunless>
    @if($paidCount || $printing)
        <section class="panel report-payment-summary" aria-labelledby="report-payment-mix-title">
            <section class="report-payment-mix">
                <h2 id="report-payment-mix-title">Payment mix</h2>
                <p>By number of payments</p>
                @include('restaurant.partials.dashboard-share', ['parts' => $parts, 'layout' => 'bar'])
            </section>
            @if($canReconcile)
                @php
                    $breakdown = $methodTotals->map(fn ($totals, $method) => [
                        'Payments' => number_format($totals['count']),
                        'Paid order value' => '₱'.number_format($totals['value'], 2),
                        'Amount received' => '₱'.number_format($totals['received'], 2),
                        'Cash change' => $method === 'cash' ? '₱'.number_format($totals['change'], 2) : '—',
                    ]);
                @endphp
                <section class="report-reconciliation" aria-label="Payment reconciliation">
                    <dl class="admin-report-values report-tender">
                        <div><dt>Gross tender</dt><dd>₱{{ number_format($grossTender, 2) }}</dd></div>
                        <div><dt>Cash change</dt><dd>₱{{ number_format($cashChange, 2) }}</dd></div>
                    </dl>
                    <div class="mod-table-wrap report-method-table-wrap">
                        <table class="mod-table admin-table report-methods-table">
                            <caption class="sr-only">Payment methods</caption>
                            <thead><tr><th scope="col">Method</th>@foreach($breakdown->first() as $label => $value)<th class="numeric" scope="col">{{ $label }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach($breakdown as $method => $values)
                                    <tr>
                                        <th scope="row">{{ $methodChoices[$method] }}</th>
                                        @foreach($values as $value)<td class="numeric">{{ $value }}</td>@endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @unless($printing)
                        <details class="report-method-cards">
                            <summary>Method totals</summary>
                            @foreach($breakdown as $method => $values)
                                <dl>
                                    <div><dt class="sr-only">Method</dt><dd>{{ $methodChoices[$method] }}</dd></div>
                                    @foreach($values as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
                                </dl>
                            @endforeach
                        </details>
                    @endunless
                </section>
            @endif
        </section>
    @endif
    <section class="panel admin-section report-recorded" id="recorded-payments" aria-labelledby="recorded-payments-title" @unless($printing) tabindex="-1" @endunless>
        <header class="report-recorded-heading">
            <div><h2 id="recorded-payments-title">Recorded payments</h2><p>Includes cancelled orders with retained payments.</p></div>
            @if(!$printing && $paidCount)
                <label class="mod-filter-field">Sort by<select name="payment_sort" form="report-filters" data-submit-change>
                    @foreach($paymentSortChoices as $key => $label)
                        <option value="{{ $key }}" @selected($reportOptions['payment_sort'] === $key)>{{ $label }}</option>
                    @endforeach
                </select></label>
            @endif
        </header>
        <div class="restaurant-report-body">
            @if($paidCount)
                @if($resetPaymentPage)<p class="admin-section-note" role="status">That page is no longer available. Showing page 1.</p>@endif
                <div class="report-payment-ledger">
                    <div class="mod-table-wrap report-recorded-wrap">
                        <table class="mod-table admin-table report-recorded-table">
                            <caption class="sr-only">Recorded payments</caption>
                            <thead><tr><th scope="col">Payment date</th><th scope="col">Order</th><th scope="col">Method</th><th scope="col">Order status</th><th class="numeric" scope="col">Paid order value</th>@if($canReconcile)<th scope="col">Staff</th><th class="numeric" scope="col">Amount received</th><th class="numeric" scope="col">Cash change</th>@endif</tr></thead>
                            <tbody>
                                @foreach($payments as $payment)
                                    <tr class="restaurant-responsive-row">
                                        <td data-label="Payment date"><time datetime="{{ $payment->paid_at->toIso8601String() }}"><span>{{ \App\Services\RestaurantBusinessDay::local($payment->paid_at)->format('j M Y') }}</span><small>{{ \App\Services\RestaurantBusinessDay::local($payment->paid_at)->format('H:i') }}</small></time></td>
                                        <th scope="row" data-label="Order"><a class="restaurant-order-reference" data-order-preview href="{{ route('restaurant.orders', ['order' => $payment->order_id]) }}">{{ $payment->order->order_number }}</a></th>
                                        <td data-label="Method">{{ $methodChoices[$payment->payment_method] }} @if($payment->status === 'refunded')<small>Refunded</small>@endif</td>
                                        <td data-label="Order status"><x-restaurant-status :name="$payment->order->status" /></td>
                                        <td class="numeric" data-label="Paid order value"><strong>₱{{ number_format($payment->order->total_amount, 2) }}</strong></td>
                                        @if($canReconcile)
                                            <td data-label="Staff">{{ $payment->order->cashier?->name ?? '—' }}@if($payment->recorded_by_name)<small>Paid to {{ $payment->recorded_by_name }}</small>@endif</td>
                                            <td class="numeric" data-label="Amount received">₱{{ number_format($payment->amount_received, 2) }}</td>
                                            <td class="numeric" data-label="Cash change">{{ $payment->payment_method === 'cash' ? '₱'.number_format($payment->change_amount, 2) : '—' }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @unless($printing)
                        <x-restaurant-pagination :records="$payments" label="recorded payments" page-indicator :sort-label="$paymentSortChoices[$reportOptions['payment_sort']]" />
                    @endunless
                </div>
            @else
                <div class="admin-empty"><h3>No payments in this range</h3><p>Apply a different payment date range.</p></div>
            @endif
        </div>
    </section>
</section>
