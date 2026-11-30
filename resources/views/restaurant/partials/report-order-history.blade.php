<section class="report-tab-panel" id="report-panel-history" @unless($printing) role="tabpanel" aria-labelledby="report-tab-history" tabindex="0" @if($section !== 'history') hidden @endif @endunless>
    <section class="panel restaurant-report-panel report-history" aria-labelledby="report-history-title">
        <header class="restaurant-report-header"><div><h2 id="report-history-title">Order history</h2><p>Orders placed in the selected date range, including unpaid orders.</p></div></header>
        <div class="restaurant-report-body">
            @if($orderHistory->isNotEmpty())
                <div class="mod-table-wrap">
                    <table class="mod-table admin-table report-history-table" role="table">
                        <caption class="sr-only">Order history</caption>
                        <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Order</th><th scope="col" role="columnheader">Placed</th><th scope="col" role="columnheader">Order type</th>@if($isAdmin)<th scope="col" role="columnheader">Created by</th>@endif<th scope="col" role="columnheader">Customers</th><th scope="col" role="columnheader">Status</th><th scope="col" role="columnheader">Payment</th><th scope="col" role="columnheader" class="numeric">Total</th></tr></thead>
                        <tbody role="rowgroup">
                            @foreach($orderHistory as $entry)
                                <tr role="row">
                                    <th scope="row" role="rowheader" data-label="Order"><a class="restaurant-order-reference" data-order-preview href="{{ route('restaurant.orders', ['order' => $entry->id]) }}">{{ $entry->order_number }}</a></th>
                                    <td role="cell" data-label="Placed"><time datetime="{{ $entry->ordered_at->toIso8601String() }}"><span>{{ \App\Services\RestaurantBusinessDay::local($entry->ordered_at)->format('j M Y') }}</span> <small>{{ \App\Services\RestaurantBusinessDay::local($entry->ordered_at)->format('H:i') }}</small></time></td>
                                    <td role="cell" data-label="Order type">{{ $entry->order_type === 'dine_in' ? 'Dine-in' : 'Takeout' }}</td>
                                    @if($isAdmin)<td role="cell" data-label="Created by">{{ $entry->cashier?->name ?? '—' }}</td>@endif
                                    <td role="cell" data-label="Customers">{{ $entry->customer_count ?? 'Not recorded' }}</td>
                                    <td role="cell" data-label="Status"><x-restaurant-status :name="$entry->status" /></td>
                                    <td role="cell" data-label="Payment"><x-restaurant-status :name="$entry->paymentState()" /> @if($entry->payment)<small>{{ $entry->payment->methodLabel() }}</small>@endif</td>
                                    <td role="cell" data-label="Total" class="numeric">₱{{ number_format($entry->total_amount, 2) }}</td>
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
