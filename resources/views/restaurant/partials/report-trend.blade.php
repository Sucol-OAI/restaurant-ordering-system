@php
    $group = $reportOptions['group'];
    $dateSpan = function (string $first, string $last): string {
        $start = Illuminate\Support\Carbon::parse($first)->format('j M Y');

        return $first === $last ? $start : $start.' to '.Illuminate\Support\Carbon::parse($last)->format('j M Y');
    };
    $gaps = [];
    foreach ($trendGaps as $position => $gap) {
        $quantity = $gap['count'].' '.Str::plural($group, $gap['count']);
        $gaps[$position] = [
            'quantity' => $quantity,
            'period' => $dateSpan($gap['from'], $gap['to']),
            'description' => $quantity.' without matching paid orders, '.$dateSpan($gap['from'], $gap['to']).'.',
        ];
    }
    $showYear = substr($from, 0, 4) !== substr($to, 0, 4)
        || substr($trend->first()['label'], -4) !== substr($trend->last()['label'], -4);
    $points = $trend->map(function (array $point, int $index) use ($group, $showYear, $gaps, $dateSpan): array {
        $label = Str::after($point['label'], 'Week of ');
        $point['shortLabel'] = $group === 'month' || $showYear
            ? substr($label, 0, -4).'’'.substr($label, -2)
            : substr($label, 0, -5);
        $partial = $point['partial'];
        $point['coverage'] = $partial ? 'Selected dates in this period are '.$dateSpan($partial['from'], $partial['to']).'.' : '';
        $point['context'] = trim(implode(' ', array_filter([
            $point['coverage'],
            isset($gaps[$index]) ? 'Gap before this period. '.$gaps[$index]['description'] : null,
            isset($gaps[$index + 1]) ? 'Gap after this period. '.$gaps[$index + 1]['description'] : null,
        ])));

        return $point;
    });
@endphp
<figure class="analytics-figure panel report-trend">
    <figcaption class="analytics-heading">
        <div><h2>Paid order value by payment date</h2>@if($printing)<p>{{ $from }} to {{ $to }} · Grouped by {{ $group }}</p>@endif</div>
        @unless($printing)
        <div class="report-chart-controls">
            <label>Group sales by<select name="group" form="report-filters" data-submit-change>
                @foreach(['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $key => $label)
                    <option value="{{ $key }}" @selected($reportOptions['group'] === $key)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Chart view<select name="chart" form="report-filters" data-submit-change>
                <option value="columns" @selected($reportOptions['chart'] === 'columns')>Bar chart</option>
                <option value="line" @selected($reportOptions['chart'] === 'line')>Line trend</option>
            </select></label>
        </div>
        @endunless
    </figcaption>
    @include('restaurant.partials.analytics-series', [
        'points' => $points, 'currency' => true, 'style' => $reportOptions['chart'], 'selected' => $points->count() > 7 ? 0 : $points->count() - 1,
        'chartGaps' => $gaps, 'chartScope' => 'Payment dates '.$from.' to '.$to.', grouped by '.$group,
    ])
</figure>
