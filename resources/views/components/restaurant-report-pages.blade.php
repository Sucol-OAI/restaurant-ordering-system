@props(['count', 'section'])
@if($count > 8)
    <nav class="admin-pagination restaurant-report-pages" data-report-pages hidden aria-label="{{ $section }} pages">
        <span role="status" data-report-page-count></span>
        <div>
            <button class="button button-secondary" type="button" data-report-shift="-1">Previous</button>
            <span aria-current="page" data-report-current-page></span>
            <button class="button button-secondary" type="button" data-report-shift="1">Next</button>
        </div>
    </nav>
@endif
