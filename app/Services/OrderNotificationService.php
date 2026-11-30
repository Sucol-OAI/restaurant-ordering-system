<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\User;
use App\Notifications\OrderActivityNotification;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrderNotificationService
{
    public const APPROVAL_NOTICE = 'order-approval';

    public function approvalSubmitted(OrderActionRequest $request, Order $order): void
    {
        User::query()->where('status', 'active')->whereIn('role', OrderActionRequest::REVIEWER_ROLES)
            ->select(['id', 'role'])->chunkById(100, function ($reviewers) use ($request, $order): void {
                $this->deliverApproval($reviewers, $request, $order, 'submitted');
            });
    }

    public function approvalDecided(OrderActionRequest $request, Order $order): void
    {
        $requester = User::query()->where('status', 'active')->whereIn('role', User::OFFICE_ROLES)
            ->where(fn ($query) => $query->where('role', '!=', 'cashier')->orWhereKey($order->user_id))
            ->find($request->requested_by);
        if ($requester) {
            $this->deliverApproval(collect([$requester]), $request, $order, $request->status);
        }
    }

    private function deliverApproval(Collection $recipients, OrderActionRequest $request, Order $order, string $event): void
    {
        $timestamp = now();
        $key = self::APPROVAL_NOTICE.':'.$request->id.':'.$event;
        $data = json_encode([
            'kind' => self::APPROVAL_NOTICE.'-'.$event,
            'request_id' => $request->id,
            'action' => $request->action,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'requester_name' => $request->requester_name,
            'reviewer_id' => $request->decided_by,
            'decided_at' => $request->decided_at?->toIso8601String(),
        ], JSON_THROW_ON_ERROR);
        $rows = $recipients->map(fn (User $recipient): array => [
            'id' => (string) Str::uuid(),
            'type' => self::APPROVAL_NOTICE,
            'notifiable_type' => $recipient->getMorphClass(),
            'notifiable_id' => $recipient->id,
            'audience_role' => $recipient->role,
            'event_key' => $key,
            'data' => $data,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        DB::table('notifications')->upsert($rows->all(), ['notifiable_id', 'notifiable_type', 'event_key'], ['event_key']);
    }

    public function paymentSaved(Order $order, User $actor): void
    {
        if ($order->status === 'pending') {
            $this->deliver($order, $actor, 'eligible', [User::KITCHEN_ROLE]);
        }
    }

    public function statusChanged(Order $order, User $actor, string $previous): void
    {
        match ($order->status) {
            'preparing' => $this->deliver($order, $actor, 'preparing', ['cashier'], $order->user_id),
            'ready' => $this->deliver($order, $actor, 'ready', ['cashier']),
            'cancelled' => match (true) {
                $previous === 'preparing' => $this->deliver($order, $actor, 'cancelledPreparing', array_keys(User::ROLE_LABELS)),
                $order->paymentState() === 'paid' => $this->deliver($order, $actor, 'cancelledPaid', array_keys(User::ROLE_LABELS)),
                default => $this->deliver($order, $actor, 'cancelledUnpaid', ['cashier'], $order->user_id),
            },
            default => null,
        };
    }

    private function deliver(Order $order, User $actor, string $kind, array $roles, ?int $owner = null): void
    {
        $notification = new OrderActivityNotification($order, $kind);
        $key = 'order:'.$order->id.':'.$kind;
        $timestamp = now();

        User::query()->where('status', 'active')->whereIn('role', $roles)->whereKeyNot($actor->id)
            ->where(fn ($query) => $query->where('role', '!=', 'cashier')->orWhereKey($order->user_id))
            ->when($owner !== null, fn ($query) => $query->whereKey($owner))
            ->select(['id', 'role'])->chunkById(100, function ($recipients) use ($notification, $key, $timestamp): void {
                $rows = $recipients->map(fn (User $recipient): array => [
                    'id' => (string) Str::uuid(),
                    'type' => OrderActivityNotification::class,
                    'notifiable_type' => $recipient->getMorphClass(),
                    'notifiable_id' => $recipient->id,
                    'data' => json_encode($notification->toDatabase($recipient), JSON_THROW_ON_ERROR),
                    'event_key' => $key,
                    'audience_role' => $recipient->role,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
                DB::table('notifications')->upsert($rows->all(), ['notifiable_id', 'notifiable_type', 'event_key'], ['event_key']);
            });
    }

    public function visibleTo(User $user): MorphMany
    {
        abort_unless($user->isActiveStaff(), 403);

        return $user->notifications()->where(function ($query) use ($user): void {
            $query->where('audience_role', $user->role);
            if (! $user->isKitchenStaff()) {
                $query->orWhereNull('audience_role');
            }
        })->when($user->role === 'cashier', fn ($query) => $query->where(function ($visible) use ($user): void {
            $visible->whereIn('data->order_id', Order::visibleTo($user)->select('id'))
                ->orWhere(fn ($other) => $other->where('type', '!=', OrderActivityNotification::class)->whereNull('data->order_id'));
        }))->orderByDesc('created_at')->orderByDesc('id');
    }

    public function referencedOrders(User $user, Collection $notifications): Collection
    {
        $orderIds = $notifications->map(fn (DatabaseNotification $notification) => $this->orderId($notification))->filter()->unique();
        if ($orderIds->isEmpty()) {
            return collect();
        }

        return Order::visibleTo($user)->select(['id', 'order_number', 'status'])->whereIntegerInRaw('id', $orderIds->values()->all())
            ->withExists(['payment as has_paid' => fn ($query) => $query->where('status', 'paid')])->get()->keyBy('id');
    }

    /** Resolve destinations together for a page of notifications. */
    public function destinations(User $user, Collection $orders): array
    {
        return $orders->filter(fn (Order $order): bool => ! $user->isKitchenStaff() || in_array($order->status, Order::ACTIVE_STATUSES, true))
            ->mapWithKeys(fn (Order $order): array => [$order->id => $user->isKitchenStaff()
            ? route('kitchen.orders.show', $order->order_number)
            : route('restaurant.orders', ['order' => $order->id])])->all();
    }

    /** @return array<string, string> */
    public function notificationDestinations(User $user, Collection $notifications, ?Collection $orders = null): array
    {
        $orderDestinations = $this->destinations($user, $orders ?? $this->referencedOrders($user, $notifications));
        $requestIds = $notifications->filter(fn (DatabaseNotification $notification): bool => $notification->type === 'account-deletion')
            ->map(fn (DatabaseNotification $notification): int => (int) ($notification->data['request_id'] ?? 0))->filter()->unique();
        $requests = $requestIds->isEmpty() ? collect() : AccountDeletionRequest::query()->whereKey($requestIds->all())
            ->get(['id', 'requester_id', 'status'])->keyBy('id');
        $access = Gate::forUser($user);
        $destinations = [];
        foreach ($notifications as $notification) {
            if ($notification->type === self::APPROVAL_NOTICE && ($notification->data['kind'] ?? null) === 'order-approval-submitted') {
                $id = (int) ($notification->data['request_id'] ?? 0);
                if ($id > 0 && OrderActionRequest::canReview($user)) {
                    $destinations[$notification->id] = route('restaurant.order-actions', ['request' => $id]);
                }

                continue;
            }
            if ($notification->type !== 'account-deletion') {
                if ($url = $orderDestinations[$this->orderId($notification)] ?? null) {
                    $destinations[$notification->id] = $url;
                }

                continue;
            }

            $record = $requests->get((int) ($notification->data['request_id'] ?? 0));
            if (! $record) {
                continue;
            }
            if (($notification->data['kind'] ?? null) === 'account-deletion-rejected') {
                if ($access->allows('viewOwn', $record)) {
                    $destinations[$notification->id] = route('profile.edit', ['deletion_request' => $record->id]).'#profile/security';
                }
            } elseif ($access->allows('review', $record)) {
                $destinations[$notification->id] = route('restaurant.users', ['deletion_request' => $record->id]);
            }
        }

        return $destinations;
    }

    /** @return array{title: string, description: string, label: string}|null */
    public function orderApprovalNotice(DatabaseNotification $notification): ?array
    {
        if ($notification->type !== self::APPROVAL_NOTICE) {
            return null;
        }
        $data = $notification->data;
        $action = OrderActionRequest::LABELS[$data['action'] ?? ''] ?? 'Order action';
        $reference = $data['order_number'] ?? 'Order unavailable';

        return match ($data['kind'] ?? null) {
            'order-approval-submitted' => ['title' => $action.' requested', 'description' => $reference.' · Requested by '.($data['requester_name'] ?? 'Staff member'), 'label' => 'Review request'],
            'order-approval-approved' => ['title' => $action.' approved', 'description' => $reference, 'label' => 'View order'],
            'order-approval-rejected' => ['title' => $action.' rejected', 'description' => $reference, 'label' => 'View order'],
            default => null,
        };
    }

    /** @return array{title: string, description: string, label: string}|null */
    public function accountDeletionNotice(DatabaseNotification $notification): ?array
    {
        if ($notification->type !== 'account-deletion') {
            return null;
        }
        $person = ($notification->data['requester_name'] ?? 'Staff member').' ('
            .(User::ROLE_LABELS[$notification->data['requester_role'] ?? ''] ?? 'Staff').')';

        return match ($notification->data['kind'] ?? null) {
            'account-deletion-submitted' => ['title' => 'Account deletion requested', 'description' => $person.' has submitted an account deletion request.', 'label' => 'Review request'],
            'account-deletion-withdrawn' => ['title' => 'Account deletion request withdrawn', 'description' => $person.' withdrew an account deletion request.', 'label' => 'View request'],
            default => ['title' => 'Account deletion request rejected', 'description' => 'An Admin reviewed your account deletion request.', 'label' => 'View decision'],
        };
    }

    public function orderId(DatabaseNotification $notification): ?int
    {
        $id = filter_var($notification->data['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    public function alertKind(User $user, DatabaseNotification $notification): ?string
    {
        return match ([$user->role, $notification->data['kind'] ?? null]) {
            [User::KITCHEN_ROLE, 'eligible'] => 'eligible',
            [User::KITCHEN_ROLE, 'cancelledPreparing'] => 'cancellation',
            ['cashier', 'ready'] => 'ready',
            default => null,
        };
    }

    public function freshUntil(DatabaseNotification $notification): ?Carbon
    {
        return $notification->created_at?->copy()->addSeconds(config('kitchen.alert_freshness_seconds'));
    }

    public function mayShowAlert(User $user, DatabaseNotification $notification, ?Order $order): bool
    {
        return $order !== null && $notification->event_key !== null && ! $notification->read_at
            && $notification->created_at <= now() && $this->freshUntil($notification) >= now()
            && $this->isActionable($user, $notification, $order, $order->has_paid);
    }

    private function isActionable(User $user, DatabaseNotification $notification, Order $order, bool $isPaid): bool
    {
        return match ($notification->data['kind'] ?? null) {
            'eligible' => $user->isKitchenStaff() && $order->status === 'pending' && $isPaid,
            'ready' => $user->role === 'cashier' && $order->status === 'ready' && $isPaid,
            'cancelledPaid', 'cancelledPreparing' => in_array($user->role, [User::KITCHEN_ROLE, 'cashier'], true)
                && $order->status === 'cancelled',
            default => false,
        };
    }

    public function claim(User $user, string $id): ?string
    {
        return DB::transaction(function () use ($user, $id): ?string {
            $user = User::query()->sharedLock()->findOrFail($user->id);
            $notification = $this->visibleTo($user)->findOrFail($id);
            $sound = $this->alertKind($user, $notification);
            $orderId = $this->orderId($notification);
            if (! $sound || ! $orderId || $notification->event_key === null || $notification->audience_role !== $user->role
                || $notification->read_at || $notification->alert_claimed_at || $notification->created_at > now()
                || $this->freshUntil($notification) < now()) {
                return null;
            }

            $order = Order::visibleTo($user)->lockForUpdate()->find($orderId);
            if (! $order) {
                return null;
            }
            $order->setRelation('payment', $order->payment()->lockForUpdate()->first());
            $now = now();
            if (! $this->isActionable($user, $notification, $order, $order->paymentState() === 'paid') || $this->freshUntil($notification) < $now) {
                return null;
            }

            // The conditional write sees current state even if another connection claimed or read it.
            $claimed = $this->visibleTo($user)->reorder()->whereKey($id)->whereNull('read_at')
                ->whereNull('alert_claimed_at')->update(['alert_claimed_at' => $now]);

            return $claimed === 1 ? $sound : null;
        }, attempts: 3);
    }
}
