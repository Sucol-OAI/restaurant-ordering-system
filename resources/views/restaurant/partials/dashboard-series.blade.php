<div class="dash-chart-caption">
    <strong>₱{{ number_format($series->sum('value'), 2) }}</strong>
    <span>Period total</span>
</div>
@include('restaurant.partials.analytics-series', [
    'points' => $series, 'selected' => $series->count() - 1, 'currency' => true,
    'style' => request('chart') === 'columns' ? 'columns' : 'line', 'showOrderCounts' => true,
])
