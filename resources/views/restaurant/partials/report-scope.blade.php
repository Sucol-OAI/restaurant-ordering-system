<div class="report-applied-scope">
    <dl aria-label="Applied report scope">
        <div class="report-applied-dates">
            <dt @class(['sr-only' => !$printing]) @if(isset($historyScope)) data-report-date-basis @endif>{{ $scopeLabel ?? 'Payment dates' }}</dt>
            <dd><x-restaurant-icon name="calendar" :size="16" /><time datetime="{{ $from }}">{{ \Illuminate\Support\Carbon::parse($from)->format('j M Y') }}</time>@if($from !== $to) <span aria-hidden="true">–</span><span class="sr-only"> to </span> <time datetime="{{ $to }}">{{ \Illuminate\Support\Carbon::parse($to)->format('j M Y') }}</time>@endif</dd>
        </div>
        @forelse($appliedFilters as $label => $value)
            <div class="workspace-filter-chip"><dt @class(['sr-only' => !$printing])>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @empty
            <div><dt @class(['sr-only' => !$printing])>{{ $scopeLabel === 'Completion dates' ? 'Time zone' : 'Secondary filters' }}</dt><dd @if(isset($historyScope)) data-report-unfiltered @endif>{{ $scopeFallback ?? ($printing ? 'None applied' : 'All payments') }}</dd></div>
        @endforelse
    </dl>
</div>
