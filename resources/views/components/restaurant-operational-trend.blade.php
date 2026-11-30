@props(['label', 'rows', 'columns', 'periodLabel' => 'Period', 'sharedScale' => false, 'printing' => false])

<section class="panel admin-section customer-trend" aria-labelledby="customer-trend-title">
    <header class="admin-section-heading customer-panel-heading">
        <div><h2 id="customer-trend-title">{{ $label }}</h2>
            @if($sharedScale)<p>Dine-in and takeout use a shared scale.</p>@endif
        </div>
        {{ $tools ?? '' }}
    </header>
    @php
        $maxima = collect($columns)->mapWithKeys(fn ($title, $key) => [$key => max(1, (int) collect($rows)->max($key))]);
        $maximum = $maxima->max();
        $hasVolume = collect($rows)->contains(fn ($row) => collect($columns)->keys()->contains(fn ($key) => ($row[$key] ?? 0) > 0));
    @endphp
    @if($hasVolume)
        @unless($printing)
            <ul class="customer-trend-legend" aria-label="Chart series">
                @foreach($columns as $title)
                    <li class="customer-trend-series-{{ $loop->index }}"><span aria-hidden="true"></span>{{ $title }}</li>
                @endforeach
            </ul>
            <div class="customer-trend-window" role="region" aria-label="Customer volume chart. Exact values are in View chart data." tabindex="0">
                <div class="customer-trend-plot" style="--periods: {{ count($rows) }}" aria-hidden="true">
                    @foreach($rows as $row)
                        <div class="customer-trend-period">
                            <div class="customer-trend-bars">
                                @foreach($columns as $key => $title)
                                    <span class="customer-trend-series-{{ $loop->index }}" style="--share: {{ 100 * $row[$key] / ($sharedScale ? $maximum : $maxima[$key]) }}%"
                                        title="{{ $title }} · {{ number_format($row[$key]) }}"></span>
                                @endforeach
                            </div>
                            <span>{{ $row['label'] }} @if($row['partial'] ?? false)(partial)@endif</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endunless
        <details class="customer-chart-data" @if($printing) open @endif>
            <summary>View chart data</summary>
            <div class="mod-table-wrap" role="region" aria-label="Customer volume by period and order type" tabindex="0">
                <table class="mod-table admin-table">
                    <thead><tr><th scope="col">{{ $periodLabel }}</th>@foreach($columns as $title)<th scope="col">{{ $title }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }} @if($row['partial'] ?? false)<small class="muted">(partial)</small>@endif</th>
                                @foreach($columns as $key => $title)
                                    <td>{{ number_format($row[$key]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @else
        <p class="muted customer-trend-empty">No recorded activity in this range.</p>
    @endif
</section>
