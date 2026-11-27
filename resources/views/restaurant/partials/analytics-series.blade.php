@php
    $count = $points->count();
    $showOrderCounts = $showOrderCounts ?? false;
    $maximum = max($showOrderCounts ? 2 : 1, $points->max('value'));
    $step = 10 ** floor(log10($maximum));
    $ceiling = ceil($maximum / $step) * $step;
    $formatValue = fn ($value) => $currency ? '₱'.number_format($value, 2) : number_format($value);
    $isReportSeries = isset($chartScope);
    $formatMark = fn ($value) => $currency && $value >= 1000
        ? ($isReportSeries && $value >= 1000000
            ? '₱'.rtrim(rtrim(number_format($value / 1000000, 2), '0'), '.').'M'
            : '₱'.rtrim(rtrim(number_format($value / 1000, 2), '0'), '.').'K')
        : ($currency ? '₱' : '').number_format($value, $currency && $ceiling < 10 && !$showOrderCounts ? 2 : 0);
    $formatReading = fn ($point) => $formatValue($point['value']).($showOrderCounts
        ? ' · '.$point['orders'].' '.\Illuminate\Support\Str::plural('order', $point['orders']).' placed' : '');
    $chartGaps = $chartGaps ?? [];
    $slots = [];
    foreach ($points as $index => $point) {
        if (isset($chartGaps[$index])) {
            $slots[] = ['gap' => $chartGaps[$index]];
        }
        $slots[] = ['point' => $point, 'index' => $index];
    }
    if (isset($chartGaps[$count])) {
        $slots[] = ['gap' => $chartGaps[$count]];
    }
    $slotCount = count($slots);
    $periodWidth = 48;
    $gapWidth = 124;
    $plotWidth = $isReportSeries ? $count * $periodWidth + count($chartGaps) * $gapWidth : 1000;
    $segments = [[]];
    if ($style === 'line') {
        $offset = 0;
        foreach ($slots as $index => $slot) {
            if (isset($slot['gap'])) {
                $segments[] = [];
                $offset += $gapWidth;
                continue;
            }
            $x = $isReportSeries ? $offset + $periodWidth / 2 : 1000 * ($index + .5) / $slotCount;
            $segments[array_key_last($segments)][] = round($x, 2).','.round(100 - $slot['point']['value'] / $ceiling * 100, 2);
            $offset += $periodWidth;
        }
    }
@endphp
<div class="analytics-columns" data-analytics-series>
    @if($chartGaps)
        <div class="report-chart-gap-toolbar">
            <p class="report-chart-gap-note" id="report-chart-gap-note">Long periods without matching paid orders are shortened in this chart.</p>
            @unless($printing ?? false)
                <button class="button button-secondary" type="button" data-view-first-gap><x-restaurant-icon name="arrow-right" /> View period without sales</button>
            @endunless
        </div>
    @endif
    <div class="analytics-column-chart" role="group" aria-label="{{ $showOrderCounts ? 'Daily paid order value and orders placed' : 'Paid order value by payment date' }}" @if($chartGaps) aria-describedby="report-chart-gap-note" @endif>
        <span class="sr-only">Use the arrow keys to compare periods.</span>
        <div class="analytics-column-axis" aria-hidden="true">
            @foreach(array_unique([$ceiling, $currency ? $ceiling / 2 : floor($ceiling / 2), 0]) as $mark)
                <span>{{ $formatMark($mark) }}</span>
            @endforeach
        </div>
        <div class="analytics-column-window">
            <div class="analytics-column-grid" data-series="{{ $style }}" style="--column-count: {{ $slotCount }}; @if($isReportSeries) --report-period-width: {{ $periodWidth }}px; --report-gap-width: {{ $gapWidth }}px; --report-plot-width: {{ $plotWidth }}px; @endif" @if(!$isReportSeries && !$showOrderCounts && $slotCount > 4) data-wide-series @endif>
                <div class="analytics-column-guides" aria-hidden="true"><span></span><span></span><span></span></div>
                @if($style === 'line')<svg class="analytics-trend-line" aria-hidden="true" viewBox="0 0 {{ $plotWidth }} 100" preserveAspectRatio="none">
                    @foreach($segments as $segment)
                        @if(count($segment) > 1)<polyline points="{{ implode(' ', $segment) }}" vector-effect="non-scaling-stroke" />@endif
                    @endforeach
                </svg>@endif
                @foreach($slots as $slot)
                    @if(isset($slot['gap']))
                        <button class="report-chart-gap" type="button" data-chart-gap tabindex="-1" aria-pressed="false"
                            data-chart-label="{{ $slot['gap']['quantity'] }} without matching paid orders"
                            data-chart-detail="{{ $slot['gap']['period'] }}"
                            data-chart-context="Based on the applied report filters."
                            aria-label="{{ $slot['gap']['description'] }} Based on the applied report filters.">
                            <span class="report-chart-gap-mark" aria-hidden="true"></span>
                            <span><strong>{{ $slot['gap']['quantity'] }}</strong><br>without matching paid orders</span>
                        </button>
                        @continue
                    @endif
                    @php
                        $point = $slot['point'];
                        $active = $slot['index'] === $selected;
                        $context = $point['context'] ?? '';
                    @endphp
                    <button type="button" class="analytics-column"
                        data-chart-date="{{ $point['label'] }}" data-chart-detail="{{ $formatReading($point) }}" tabindex="{{ $active ? 0 : -1 }}"
                        @if($context) data-chart-context="{{ $context }}" @endif
                        aria-label="{{ $point['label'] }}, {{ $formatReading($point) }}{{ $context ? '. '.$context : '' }}" aria-pressed="{{ $active ? 'true' : 'false' }}">
                        <span class="analytics-column-scale" style="--column-height: {{ round(100 * $point['value'] / $ceiling, 2) }}%" aria-hidden="true"><span></span></span>
                        <span class="analytics-column-date">{{ $point['shortLabel'] ?? $point['label'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>
    <p class="analytics-column-reading" data-report-reading role="status">
        <strong>{{ $points[$selected]['label'] }}</strong> <span>{{ $formatReading($points[$selected]) }}</span>
        @isset($chartScope)<span class="report-chart-coverage" data-chart-reading-context>{{ $points[$selected]['context'] }}</span>@endisset
    </p>
    <details class="analytics-data"><summary>View chart data</summary>
        <table class="dash-table" @if($chartGaps) aria-describedby="report-chart-gap-note" @endif>
            @isset($chartScope)<caption class="sr-only">{{ $chartScope }}</caption>@endisset
            <thead><tr><th scope="col">{{ $showOrderCounts ? 'Period' : 'Payment period' }}</th><th class="numeric" scope="col">{{ $currency ? 'Paid order value' : 'Orders placed' }}</th>@if($showOrderCounts)<th class="numeric" scope="col">Orders placed</th>@endif</tr></thead>
            <tbody>
                @foreach($slots as $slot)
                    @if(isset($slot['gap']))
                        <tr class="report-chart-gap-row" data-chart-gap-row><td colspan="2">{{ $slot['gap']['description'] }}</td></tr>
                        @continue
                    @endif
                    @php
                        $point = $slot['point'];
                    @endphp
                    <tr><th scope="row">{{ $point['label'] }}@if(!empty($point['coverage']))<small class="report-chart-coverage">{{ $point['coverage'] }}</small>@endif</th><td class="numeric">{{ $formatValue($point['value']) }}</td>@if($showOrderCounts)<td class="numeric">{{ $point['orders'] }}</td>@endif</tr>
                @endforeach
            </tbody>
        </table>
    </details>
</div>
