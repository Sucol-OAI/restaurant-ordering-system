@props(['records', 'label', 'alwaysShowRange' => false, 'pageIndicator' => false, 'sortLabel' => null])
@if($sortLabel)
    <div class="mod-pagination report-payment-pagination" @if($records->hasPages()) role="navigation" aria-label="{{ ucfirst($label) }} pages" @endif>
        <div class="report-page-meta">
            <strong>{{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }} <span class="sr-only">{{ $label }}</span></strong>
            <small><span aria-current="page">Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span><span class="report-page-sort"> · {{ $sortLabel }}</span></small>
        </div>
        @if($records->hasPages())
            <div class="report-page-arrows">
                @if($records->onFirstPage())
                    <button class="button button-secondary" type="button" aria-label="Previous page" disabled><x-restaurant-icon name="arrow-left" /></button>
                @else
                    <a class="button button-secondary" href="{{ $records->previousPageUrl() }}" aria-label="Previous page"><x-restaurant-icon name="arrow-left" /></a>
                @endif
                @if($records->hasMorePages())
                    <a class="button button-secondary" href="{{ $records->nextPageUrl() }}" aria-label="Next page"><x-restaurant-icon name="arrow-right" /></a>
                @else
                    <button class="button button-secondary" type="button" aria-label="Next page" disabled><x-restaurant-icon name="arrow-right" /></button>
                @endif
            </div>
        @endif
    </div>
@elseif($records->hasPages() || ($alwaysShowRange && $records->isNotEmpty()))
    <nav @class(['mod-pagination', 'admin-pagination' => $alwaysShowRange]) aria-label="{{ ucfirst($label) }} pages">
        <span>{{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }}{{ $alwaysShowRange ? '' : ' '.$label }}</span>
        @if($records->hasPages())
        <div>
            @if($records->onFirstPage())<button class="mod-page-button" type="button" disabled>Previous</button>
            @else<a class="mod-page-button button" href="{{ $records->previousPageUrl() }}">Previous</a>@endif
            @if($pageIndicator)<span aria-current="page">Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>@endif
            @if($records->hasMorePages())<a class="mod-page-button button" href="{{ $records->nextPageUrl() }}">Next</a>
            @else<button class="mod-page-button" type="button" disabled>Next</button>@endif
        </div>
        @endif
    </nav>
@endif
