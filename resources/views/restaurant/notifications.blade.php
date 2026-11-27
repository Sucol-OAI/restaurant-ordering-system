@extends('layouts.restaurant')

@section('title', 'Notifications')
@section('view', 'notifications')

@section('contents')
<section class="support-page" aria-labelledby="notifications-title">
    <header class="support-title"><h1 id="notifications-title">Notifications</h1><p class="muted">Notification history · {{ auth()->user()->name }}</p></header>
    <div class="panel support-panel notification-history" data-notification-history>
        <div class="notification-history-tools">
        <form class="notification-history-action" method="POST" action="{{ route('restaurant.notifications.read-all') }}" data-notification-form="all">@csrf @method('PATCH')
            <button class="button button-secondary" type="submit" @disabled(! $hasUnreadNotifications)>Mark all read</button>
        </form>
        <a class="button button-quiet" href="{{ request()->fullUrl() }}" data-notification-refresh><x-restaurant-icon name="refresh" /> Refresh history</a>
        </div>
        <p class="notification-state" data-notification-state role="status" hidden></p>
        <div data-notification-records>@include('restaurant.partials.notification-history-records')</div>
    </div>
</section>
@endsection
