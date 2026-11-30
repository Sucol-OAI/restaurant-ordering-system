@extends('layouts.restaurant')

@section('title', 'Order Approvals')
@section('view', 'order-approvals')

@section('contents')
<section class="mod-workspace">
    <header class="mod-heading"><div><h1>Order Approvals</h1><p>Review requests from individual staff accounts.</p></div></header>
    <x-restaurant-errors />
    @if(session('success'))<p class="ov-record-message" role="status">{{ session('success') }}</p>@endif
    @forelse($requests as $approval)
        @php($details = $approval->details)
        <article class="panel ov-record-section">
            <h2>{{ \App\Models\OrderActionRequest::LABELS[$approval->action] }}</h2>
            <dl class="ov-info-list">
                <div><dt>Order</dt><dd><a class="restaurant-order-reference" href="{{ route('restaurant.orders', ['order' => $approval->order_id]) }}">{{ $approval->order->order_number }}</a></dd></div>
                <div><dt>Requested by</dt><dd>{{ $approval->requester_name }} · Staff #{{ $approval->requested_by }}</dd></div>
                <div><dt>Requested at</dt><dd>{{ \App\Services\RestaurantBusinessDay::local($approval->created_at)->format('M j, Y, g:i A') }}</dd></div>
                <div><dt>Reason</dt><dd>{{ $details['reason'] }}</dd></div>
                @include('restaurant.partials.order-action-impact')
            </dl>
            <form method="POST" action="{{ route('restaurant.order-actions.decide', $approval) }}">
                @csrf
                @if($approval->action === 'refund')
                    <p><label><input type="checkbox" name="refund_verified" value="1" required> I verified the customer received the full refund.</label></p>
                @endif
                <label class="ov-field"><span>Supervisor password</span><input name="current_password" type="password" autocomplete="current-password" required></label>
                <button type="submit" class="button button-primary" name="decision" value="approve">Approve</button>
                <button type="submit" class="button button-secondary" name="decision" value="reject" formnovalidate>Reject</button>
            </form>
        </article>
    @empty
        <div class="panel admin-empty"><p>No order actions are awaiting approval.</p></div>
    @endforelse
    <x-restaurant-pagination :records="$requests" label="approval requests" />
</section>
@endsection
