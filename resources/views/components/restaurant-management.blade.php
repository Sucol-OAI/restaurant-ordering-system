@props(['title', 'directory', 'description', 'route', 'records', 'columns', 'add' => null, 'search' => 'Search records', 'searchValue' => null, 'placeholder' => null, 'emptyTitle' => null, 'emptyDescription' => null, 'hasRecords' => null, 'pageIndicator' => false, 'recoverPage' => false])
@php
    $showEmpty = $emptyTitle && ($hasRecords === null ? request()->query() === [] : !$hasRecords);
    $stalePage = $recoverPage && $records->total() > 0 && $records->currentPage() > $records->lastPage();
@endphp
<section {{ $attributes->class(['mod-workspace management-list admin-screen']) }}>
    <header class="mod-heading">
        <div><h1>{{ $title }}</h1><p>{{ $description }}</p></div>
        @isset($headingActions)<div class="deletion-actions">{{ $headingActions }}@endisset
        @if($add)<button class="button button-primary" type="button" data-dialog-open="record-create" aria-haspopup="dialog"><x-restaurant-icon name="plus" /> {{ $add }}</button>@endif
        @isset($headingActions)</div>@endisset
    </header>
    @unless(old('_record_form'))<x-restaurant-errors />@endunless
    {{ $summary ?? '' }}
    <section @class(['panel admin-section admin-list-panel restaurant-directory', 'restaurant-operational-directory' => $emptyTitle]) aria-labelledby="directory-title">
        <header class="admin-section-heading"><h2 id="directory-title">{{ $directory }}</h2></header>
        @isset($toolbar)
            {{ $toolbar }}
        @else
        <form class="admin-filter" method="GET" action="{{ route($route) }}">
            <label class="mod-filter-field"><span>{{ $search }}</span>
                <input name="search" type="search" value="{{ $searchValue ?? request('search') }}" placeholder="{{ $placeholder ?? $search }}">
            </label>
            {{ $filters ?? '' }}
            <div class="admin-form-actions">
                <button class="button button-secondary" type="submit">Apply filters</button>
                <a class="button button-secondary" href="{{ route($route) }}">Clear filters</a>
            </div>
            <p class="management-filter-summary" role="status">
                @if($stalePage) {{ $records->total() }} matching {{ Str::plural('record', $records->total()) }}
                @elseif($records->isEmpty()) {{ $hasRecords === false ? 'No records yet' : 'No matching records' }}
                @elseif($records->hasPages()) Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }}
                @elseif($recoverPage) Showing {{ $records->total() }} {{ Str::plural('record', $records->total()) }}
                @elseif($emptyTitle) Showing all records
                @else Showing all {{ $records->total() }} {{ Str::plural('record', $records->total()) }} @endif
            </p>
        </form>
        @endisset
        @if($records->isNotEmpty() || !$emptyTitle)
        <div class="mod-table-wrap"><table @class(['mod-table', 'admin-table' => $emptyTitle])>
            <caption class="sr-only">{{ $title }}</caption>
            <thead><tr>@foreach($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
            <tbody>{{ $slot }}</tbody>
        </table></div>
        @endif
        @if($stalePage)
            <div class="mod-empty"><x-restaurant-icon name="orders" />
                <h3>This page is no longer available</h3>
                <p>Return to the first page of the current results.</p>
                <a class="button button-secondary" href="{{ $records->url(1) }}">Go to first page</a>
            </div>
        @elseif($records->isEmpty())
            <div class="mod-empty"><x-restaurant-icon :name="$showEmpty ? 'orders' : 'search'" />
                <h2>{{ $showEmpty ? $emptyTitle : 'No matching records' }}</h2>
                <p>{{ $showEmpty ? $emptyDescription : 'Clear your filters to see all records.' }}</p>
                @if($emptyTitle && !$showEmpty)<a class="button button-secondary" href="{{ route($route) }}">Clear filters</a>@endif
            </div>
        @endif
        @unless($stalePage)
            <x-restaurant-pagination :records="$records" label="records" :always-show-range="(bool) $emptyTitle" :page-indicator="$pageIndicator" />
        @endunless
    </section>
</section>
