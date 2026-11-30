@php
    $customers = collect($types)->flatMap(function ($label, $type) use ($report) {
        $volume = $report['volume'][$type] ?? null;
        $counted = (int) ($volume->counted ?? 0);
        $eligible = (int) ($volume->eligible ?? 0);
        $total = (int) ($volume->customers ?? 0);

        return [
            ['user', 'Recorded '.strtolower($label).' customers', $counted || !$eligible ? number_format($total) : 'Unavailable', "{$counted} of {$eligible} completed orders with a valid count"],
            ['orders', $label.' · Average recorded customers per order', $counted ? number_format($total / $counted, 2) : 'Unavailable', 'Counted completed orders'],
        ];
    });
@endphp
<div class="customer-report-content">
<p class="customer-report-note">Counts are recorded per order. The same dining party may appear on more than one order. Older takeout counts may reflect a different interpretation.</p>
@if($report['undated'])
    <p class="customer-report-note">{{ number_format($report['undated']) }} {{ Str::plural('completed order', $report['undated']) }} in the available history {{ $report['undated'] == 1 ? 'lacks' : 'lack' }} a reliable completion date and cannot be assigned to a period.</p>
@endif
<x-restaurant-summary-cards label="Recorded customers on completed orders" class="customer-volume-summary" :metrics="$customers" />
<x-restaurant-operational-trend label="Customer volume by completion date" :rows="$report['trend']" :columns="$types" :shared-scale="true" :printing="$printing">
    @unless($printing)
        <x-slot:tools>
            <form class="customer-group-form" method="GET" action="{{ route('restaurant.reports') }}">
                @foreach(['section' => 'customers'] + \Illuminate\Support\Arr::except($period->parameters(), ['group']) as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <label class="mod-filter-field">
                    <span>Group by</span>
                    <select name="group" data-submit-change>
                        @foreach(\App\Services\OperationalReportPeriod::GROUPS as $key => $value)
                            <option value="{{ $key }}" @selected($period->group === $key)>{{ $value }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button class="button button-secondary" type="submit">Apply grouping</button></noscript>
            </form>
        </x-slot:tools>
    @endunless
</x-restaurant-operational-trend>

@isset($report['spend'])
    <x-restaurant-summary-cards label="Average spend per recorded customer" class="customer-spend-summary" :metrics="collect($types)->map(function ($label, $type) use ($report) {
        $spend = $report['spend'][$type] ?? null;
        $counted = (int) ($report['volume'][$type]->counted ?? 0);
        return [
            'banknote', $label.' · Average spend per recorded customer',
            ($spend->customers ?? 0) ? '₱'.number_format($spend->cents / 100 / $spend->customers, 2) : 'Unavailable',
            ($spend->matched ?? 0).' of '.$counted.' counted orders with matching payment · net as of period end',
        ];
    })" />
    <div class="customer-report-pair">
    <section class="panel admin-section customer-detail-panel" aria-labelledby="customer-handoff-title">
        <header class="admin-section-heading customer-panel-heading"><div><h2 id="customer-handoff-title">Peak customer handoff hours</h2><p>Grouped by recorded completion hour.</p></div></header>
        <ul class="customer-handoff-list">
            @foreach($types as $type => $label)
                @php
                    $hours = $report['handoffs'][$type] ?? collect();
                    $maximum = $hours->max('customers');
                    $peaks = $hours->where('customers', $maximum)->map(fn ($row) => sprintf('%02d:00–%02d:59', $row->local_hour, $row->local_hour));
                @endphp
                <li><strong>{{ $label }}</strong><span>{{ $peaks->isEmpty() ? 'Unavailable' : $peaks->implode(', ').' · '.number_format($maximum).' recorded customers per peak hour' }}</span></li>
            @endforeach
        </ul>
    </section>
    <section class="panel admin-section customer-detail-panel" aria-labelledby="customer-size-title">
        <header class="admin-section-heading customer-panel-heading"><div><h2 id="customer-size-title">Recorded dine-in size distribution</h2><p>Recorded size per completed order.</p></div></header>
        <ul class="customer-size-list">
            @foreach(['one' => '1 person', 'two' => '2 people', 'three_four' => '3–4 people', 'five_plus' => '5 or more people'] as $key => $label)
                @php
                    $count = $report['sizes']->{$key} ?? 0;
                    $maximum = max(1, max((array) $report['sizes']));
                @endphp
                <li>
                    <span>{{ $label }}</span><strong>{{ number_format($count) }} {{ Str::plural('order', $count) }}</strong>
                    <meter aria-hidden="true" min="0" max="{{ $maximum }}" value="{{ $count }}"></meter>
                </li>
            @endforeach
        </ul>
    </section>
    </div>
    <section class="panel admin-section customer-detail-panel" aria-labelledby="customer-comparison-title">
        <header class="admin-section-heading customer-panel-heading"><div><h2 id="customer-comparison-title">Customer volume period comparison</h2>
            <p>Previous period · {{ $report['priorPeriod']->from->toFormattedDateString() }} – {{ $report['priorPeriod']->to->toFormattedDateString() }}</p></div></header>
        <div class="mod-table-wrap" role="region" aria-label="Customer period comparison" tabindex="0">
            <table class="mod-table admin-table">
                <thead><tr><th scope="col">Order type</th><th scope="col">Previous · coverage</th><th scope="col">Selected · coverage</th><th scope="col">Difference</th><th scope="col">Change</th></tr></thead>
                <tbody>
                    @foreach($report['comparison'] as $type => $values)
                        <tr>
                            <th scope="row">{{ $types[$type] }}</th>
                            <td data-label="Previous">{{ $values['prior'] }} · {{ $report['prior'][$type]->counted ?? 0 }}/{{ $report['prior'][$type]->eligible ?? 0 }} orders</td>
                            <td data-label="Selected">{{ $values['current'] }} · {{ $report['volume'][$type]->counted ?? 0 }}/{{ $report['volume'][$type]->eligible ?? 0 }} orders</td>
                            <td data-label="Difference">{{ $values['difference'] }}</td>
                            <td data-label="Change">{{ $values['percent'] === null ? 'Unavailable' : number_format($values['percent'], 1).'%' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endisset
</div>
