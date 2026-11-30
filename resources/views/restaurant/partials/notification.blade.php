@php
    $event = $notification->data['event'] ?? null;
    $reference = $notification->data['order_number'] ?? 'Order unavailable';
    $inbox = app(\App\Services\OrderNotificationService::class);
    $accountNotice = $inbox->accountDeletionNotice($notification);
    $orderApproval = $inbox->orderApprovalNotice($notification);
    $requestNotice = $accountNotice ?? $orderApproval;
    $destination = $destinations[$notification->id] ?? null;
    $message = $requestNotice['title'] ?? match ($notification->data['kind'] ?? $event) {
        'eligible' => 'Ready to prepare',
        'preparing' => 'Preparation started',
        'ready' => 'Order ready for handoff',
        'cancelledUnpaid' => 'Unpaid order cancelled',
        'cancelledPaid' => 'Order cancelled',
        'cancelledPreparing' => 'Order cancelled during preparation',
        'order.created' => 'New order',
        'order.status_changed' => 'Order · '.ucfirst($notification->data['status'] ?? 'updated'),
        'payment.completed' => 'Payment recorded',
        default => 'Order update',
    };
@endphp
    <li class="notification-item" data-notification-id="{{ $notification->id }}" @if($accountNotice) data-account-deletion-notice @endif data-unread="{{ $notification->read_at ? 'false' : 'true' }}">
        <x-restaurant-icon :name="$accountNotice ? 'user' : ($event === 'payment.completed' ? 'wallet' : 'orders')" />
        <div><strong>{{ $message }}</strong>
            @if($requestNotice)<p>{{ $requestNotice['description'] }}</p>@endif
            <p data-notification-ref>@if($destination)<a data-notification-open href="{{ $destination }}">{{ $requestNotice['label'] ?? $reference }}</a>@elseif(!$requestNotice){{ $reference }}@endif</p>
            @if(!$destination)<span class="notification-unavailable">{{ $requestNotice ? 'Request unavailable' : 'Order unavailable' }}</span>@endif
            <span class="notification-read">{{ $notification->read_at ? 'Read' : 'Unread' }}</span>
        </div>
        <div class="notification-item-actions">
            <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $accountNotice ? $notification->created_at->diffForHumans() : \App\Services\RestaurantBusinessDay::local($notification->created_at)->format('M j, g:i A') }}</time>
            @unless($notification->read_at)
                <form method="POST" action="{{ route('restaurant.notifications.read', $notification->id) }}" data-notification-form="one">
                    @csrf @method('PATCH')
                    @if($inBell ?? false)
                        <input type="hidden" name="bell" value="1">
                    @else
                        <input type="hidden" name="history" value="1">
                        <input type="hidden" name="page" value="{{ $historyPage }}">
                    @endif
                    <button class="button button-quiet notification-read-action" type="submit" aria-label="Mark {{ $message }} {{ $reference }} as read">Mark read</button>
                </form>
            @endunless
        </div>
    </li>
