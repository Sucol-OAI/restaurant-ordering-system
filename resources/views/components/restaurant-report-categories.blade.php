@props(['active', 'dates'])

<nav class="report-primary-tabs" aria-label="Report categories">
    <a href="{{ route('restaurant.reports', $dates) }}" @if($active === 'operational') aria-current="page" @endif>Operational Reports</a>
    <a href="{{ route('restaurant.reports', ['section' => 'customers'] + $dates) }}" @if($active === 'customers') aria-current="page" @endif>Customer Analytics</a>
</nav>
