@php
    $ranking = $best->take(5);
    $rankField = $rankByRevenue ? 'revenue' : 'quantity_sold';
    $rankMaximum = max(1, $ranking->max($rankField));
    $revenueLabel = '₱'.number_format($menuMetrics['revenueCents'] / 100, 2);
    $itemNames = $best->countBy('item_name');
@endphp
<section class="report-tab-panel" id="report-panel-menu" @unless($printing) role="tabpanel" aria-labelledby="report-tab-menu" tabindex="0" @if($section !== 'menu') hidden @endif @endunless>
    <x-restaurant-summary-cards label="Menu performance totals" class="menu-report-metrics" :metrics="[
        ['orders', 'Total menu items sold', number_format($menuMetrics['quantity']), 'Total quantity sold'],
        ['cutlery', 'Unique menu items sold', number_format($menuMetrics['uniqueItems']), 'Different menu items purchased'],
        ['banknote', 'Total menu item revenue', $revenueLabel, 'Revenue from saved line subtotals'],
    ]" />
    <section class="panel report-menu-performance" aria-labelledby="menu-performance-title">
        <header class="report-menu-heading">
            <div><h2 id="menu-performance-title">Menu item performance</h2><p>Revenue uses saved line subtotals from paid orders.</p></div>
            @if(!$printing && $best->isNotEmpty())
                <label class="mod-filter-field">Sort by<select name="rank" form="report-filters" data-submit-change>
                    @foreach($rankChoices as $key => $label)<option value="{{ $key }}" @selected($reportOptions['rank'] === $key)>{{ $label }}</option>@endforeach
                </select></label>
            @endif
        </header>
        @if($best->isNotEmpty())
            <div class="report-menu-grid">
                <section class="report-menu-ranking" aria-labelledby="menu-ranking-title">
                    <h3 id="menu-ranking-title">Menu item ranking</h3>
                    @if($ranking->count() < $best->count())
                        <p class="admin-section-note">First {{ $ranking->count() }} of {{ number_format($best->count()) }} menu items</p>
                    @endif
                    <ol class="analytics-ranking" role="list">
                        @foreach($ranking as $item)
                            <li>
                                <div class="analytics-rank-label">
                                    <span class="report-rank-position"><span class="sr-only">Rank </span>{{ $loop->iteration }}.</span>
                                    <strong>{{ $item->item_name }}@if($itemNames[$item->item_name] > 1)<small>Item #{{ $item->id }}</small>@endif</strong>
                                    <data value="{{ $item->{$rankField} }}"><span class="sr-only">{{ $rankByRevenue ? 'Revenue' : 'Quantity sold' }} </span>{{ $rankByRevenue ? '₱'.number_format($item->revenue, 2) : number_format($item->quantity_sold) }}</data>
                                </div>
                                <div class="analytics-rank-track" aria-hidden="true"><span style="--bar-share: {{ 100 * $item->{$rankField} / $rankMaximum }}%"></span></div>
                            </li>
                        @endforeach
                    </ol>
                </section>
                <section class="report-menu-breakdown" aria-labelledby="menu-breakdown-title">
                    <h3 id="menu-breakdown-title">Menu item breakdown</h3>
                    <div class="mod-table-wrap" data-report-table>
                        <table class="mod-table report-menu-table" aria-labelledby="menu-breakdown-title">
                            <thead><tr><th scope="col">Rank</th><th scope="col">Menu item</th><th scope="col" class="numeric">Quantity sold</th><th scope="col" class="numeric">Revenue</th></tr></thead>
                            <tbody>
                                @foreach($best as $item)
                                    <tr>
                                        <td class="report-rank-position">{{ $loop->iteration }}</td>
                                        <th scope="row">{{ $item->item_name }}@if($itemNames[$item->item_name] > 1)<small>Item #{{ $item->id }}</small>@endif</th>
                                        <td class="numeric">{{ number_format($item->quantity_sold) }}</td>
                                        <td class="numeric">₱{{ number_format($item->revenue, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th scope="row" colspan="2">Total</th><td class="numeric">{{ number_format($menuMetrics['quantity']) }}</td><td class="numeric">{{ $revenueLabel }}</td></tr></tfoot>
                        </table>
                        @unless($printing)<x-restaurant-report-pages :count="$best->count()" section="Menu performance" />@endunless
                    </div>
                </section>
            </div>
        @else
            <div class="admin-empty"><h3>No menu items sold in this range</h3><p>Choose another payment date range or clear secondary filters.</p></div>
        @endif
    </section>
</section>
