@extends('layouts.restaurant')

@section('title', 'Order Approvals')
@section('view', 'order-approvals')

@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/order-approvals.css') }}">
@endpush

@section('contents')
@fragment('order-approvals')
<section class="mod-workspace approval-workspace" data-approval-workspace aria-labelledby="approval-heading">
    <header class="mod-heading">
        <div><h1 id="approval-heading" tabindex="-1">Order Approvals</h1><p>Review order exceptions and their decisions.</p></div>
    </header>
    @unless(session('approval_review'))<x-restaurant-errors />@endunless
    @if(session('success'))<p class="ov-record-message" role="status">{{ session('success') }}</p>@endif

    <dl class="admin-report-values approval-summary" data-approval-summary data-pending="{{ $totals['pending'] }}" aria-label="Order approval totals">
        @foreach(['pending' => 'Pending review', 'approved' => 'Approved today', 'rejected' => 'Rejected today'] as $key => $label)
            <div><dt>{{ $label }}</dt><dd>{{ $totals[$key] ?? 0 }}</dd></div>
        @endforeach
    </dl>

    <section class="panel approval-directory" aria-labelledby="approval-requests-title">
        <h2 id="approval-requests-title">Requests</h2>
        <form class="approval-filters" method="GET" action="{{ route('restaurant.order-actions') }}">
            <label class="mod-filter-field"><span>Search requests</span><input type="search" name="search" maxlength="100" value="{{ $search }}" placeholder="Order reference or requesting staff"></label>
            <x-restaurant-filter name="status" label="Status" :all="null" :selected="$status"
                :options="['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All statuses']" />
            <button type="submit" class="button button-secondary">Apply filters</button>
            @if($search !== '' || $status !== 'pending')
                <a class="button button-quiet" href="{{ route('restaurant.order-actions') }}">Clear filters</a>
            @endif
        </form>
        <div data-approval-results>
            @if($requests->isNotEmpty())
                <p class="muted approval-result-count" role="status">{{ $requests->total() }} {{ Str::plural('request', $requests->total()) }}</p>
                <ul class="approval-list">
                    @foreach($requests as $approval)
                        <li data-sync-key="{{ $approval->id }}">
                            <div class="approval-record">
                                <h3>{{ \App\Models\OrderActionRequest::LABELS[$approval->action] }}</h3>
                                <a class="restaurant-order-reference" href="{{ route('restaurant.orders', ['order' => $approval->order_id]) }}">{{ $approval->order->order_number }}</a>
                            </div>
                            <div class="approval-requester">
                                <strong>{{ $approval->requester_name }}</strong>
                                <small class="muted"><time datetime="{{ $approval->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($approval->created_at)->format('M j, Y, g:i A') }}</time></small>
                            </div>
                            <div class="approval-row-actions">
                                <x-restaurant-status :name="$approval->status === 'pending' ? 'Pending review' : $approval->status" />
                                <button type="button" class="button button-secondary" data-dialog-open="approval-review-{{ $approval->id }}" aria-haspopup="dialog"
                                    aria-label="{{ $approval->status === 'pending' ? 'Review' : 'View' }} request {{ $approval->id }} for {{ $approval->order->order_number }}">{{ $approval->status === 'pending' ? 'Review request' : 'View decision' }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <x-restaurant-pagination :records="$requests" label="approval requests" />
            @else
                <div class="mod-empty">
                    <h3>{{ $requests->total() > 0 ? 'This page is no longer available' : ($status === 'pending' && $search === '' ? 'No requests awaiting review' : 'No matching requests') }}</h3>
                    @if($requests->total() > 0)
                        <a class="button button-secondary" href="{{ $requests->url(1) }}">Go to first page</a>
                    @else
                        <p>{{ $status === 'pending' && $search === '' ? 'New order exceptions will appear here.' : 'Try a different search or status.' }}</p>
                    @endif
                </div>
            @endif
        </div>
    </section>
    <div data-approval-dialogs>
        @foreach($reviews as $approval)
            @include('restaurant.partials.order-approval-review', ['blocker' => $blockers->get($approval->id), 'reopen' => $reviewId === $approval->id])
        @endforeach
    </div>
</section>
@endfragment
@endsection
