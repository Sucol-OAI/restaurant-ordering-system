@php
    $sum = $parts->sum();
    $paymentLabels = \App\Domain\Payments\PaymentOption::labels();
    $colors = ['cash' => '--accent', 'gcash' => '--chart-3', 'debit_card' => '--chart-2', 'credit_card' => '--chart-4', 'maya' => '--chart-5', 'grabpay' => '--chart-6', 'shopeepay' => '--chart-7', 'pending' => '--warning', 'preparing' => '--info', 'ready' => '--success', 'completed' => '--accent', 'cancelled' => '--error'];
    $bar = ($layout ?? null) === 'bar';
    if ($bar) {
        $colors['preparing'] = '--warning';
    }
    // Payment methods without a dedicated shade reuse the existing chart palette.
    $extraColors = ['--chart-2', '--chart-3', '--chart-4', '--chart-5', '--chart-6', '--chart-7'];
    foreach (array_keys($parts->all()) as $index => $method) {
        $colors[$method] ??= $extraColors[$index % count($extraColors)];
    }
    $offset = 0;
    $segments = [];
    foreach ($parts as $label => $count) {
        $end = $offset + ($sum ? 100 * $count / $sum : 0);
        if ($count > 0) {
            $segments[] = 'var('.$colors[$label].') '.$offset.'% '.$end.'%';
        }
        $offset = $end;
    }
@endphp
<div @class(['analytics-share', 'report-analytics-share' => $bar])>
    @if($bar)
        <div class="report-share-bar" aria-hidden="true">
            @foreach($parts as $label => $count)
                @if($count > 0)<span style="width: {{ 100 * $count / $sum }}%; background: var({{ $colors[$label] }})"></span>@endif
            @endforeach
        </div>
    @elseif(isset($unit))
        <div class="analytics-donut" aria-hidden="true" style="--donut-stops: {{ $sum ? implode(', ', $segments) : 'var(--raised), var(--raised)' }}">
            <div><strong>{{ $sum }}</strong><span>{{ $unit }}</span></div>
        </div>
    @else
        <div class="restaurant-donut" aria-hidden="true" style="--share: {{ $sum ? 'conic-gradient('.implode(', ', $segments).')' : 'var(--raised)' }}"></div>
    @endisset
    <ul class="analytics-share-labels">
        @foreach($parts as $label => $count)
            @php($share = $sum ? 100 * $count / $sum : 0)
            <li style="--chart-color: var({{ $colors[$label] }})"><i aria-hidden="true"></i><span>{{ $paymentLabels[$label] ?? ucfirst($label) }}</span><strong>{{ $bar ? number_format($count) : $count }}</strong><small>{{ $bar && $share > 0 && $share < .1 ? '<0.1' : round($share, $bar || isset($unit) ? 1 : 0) }}%</small></li>
        @endforeach
    </ul>
</div>
