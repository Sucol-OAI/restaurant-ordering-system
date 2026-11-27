@if($notifications->isNotEmpty())
    <ul class="notification-list">
        @foreach($notifications as $notification)
            @include('restaurant.partials.notification', ['historyPage' => $notifications->currentPage(), 'destinations' => $notificationHistoryDestinations])
        @endforeach
    </ul>
@else
    <p class="muted notification-empty">No notifications yet.</p>
@endif
<x-restaurant-pagination :records="$notifications" label="notifications" />
