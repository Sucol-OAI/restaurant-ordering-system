<section class="report-tab-panel" id="report-panel-history" @unless($printing) role="tabpanel" aria-labelledby="report-tab-history" tabindex="0" @if($section !== 'history') hidden @endif @endunless>
    <section class="panel restaurant-report-panel">
        <header class="restaurant-report-header"><div><h2>Order history</h2><p>Orders placed in the selected date range, including unpaid orders.</p></div></header>
        <div class="restaurant-report-body">
            @if($orderHistory->isNotEmpty())
                <div class="mod-table-wrap">
                    <table class="mod-table admin-table">
                        <caption class="sr-only">Order history</caption>
                        <thead><tr><th scope="col">Order</th><th scope="col">Placed</th>@if($canReconcile)<th scope="col">Created by</th>@endif<th scope="col">Customers</th><th scope="col">Status</th><th scope="col">Payment</th><th scope="col" class="numeric">Total</th></tr></thead>
                        <tbody>
                            @foreach($orderHistory as $entry)
                                <tr class="restaurant-responsive-row">
                                    <th scope="row" data-label="Order"><a class="restaurant-order-reference" data-order-preview href="{{ route('restaurant.orders', ['order' => $entry->id]) }}">{{ $entry->order_number }}</a></th>
                                    <td data-label="Placed"><time datetime="{{ $entry->ordered_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($entry->ordered_at)->format('j M Y, H:i') }}</time></td>
                                    @if($canReconcile)<td data-label="Created by">{{ $entry->cashier?->name ?? '—' }}</td>@endif
                                    <td data-label="Customers">{{ $entry->customer_count ?? 'Not recorded' }}</td>
                                    <td data-label="Status"><x-restaurant-status :name="$entry->status" /></td>
                                    <td data-label="Payment"><x-restaurant-status :name="$entry->paymentState()" /> @if($entry->payment)<small>{{ $entry->payment->methodLabel() }}</small>@endif</td>
                                    <td data-label="Total" class="numeric">₱{{ number_format($entry->total_amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @unless($printing)<x-restaurant-pagination :records="$orderHistory" label="orders" />@endunless
            @else
                <p class="admin-section-note">No orders placed in this range.</p>
            @endif
        </div>
    </section>
</section>
