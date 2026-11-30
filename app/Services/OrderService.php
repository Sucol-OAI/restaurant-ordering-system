<?php

namespace App\Services;

use App\Domain\Orders\OrderCalculator;
use App\Models\ActivityLog;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\QrPhCheckout;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderService
{
    private const TRANSITIONS = [
        'pending' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private ActivityLogService $logs,
        private TableStatusService $tables,
        private OrderNotificationService $notifications,
        private WorkspaceRevisionService $revisions,
    ) {}

    public function create(array $data, User $cashier): Order
    {
        return DB::transaction(function () use ($data, $cashier): Order {
            $key = isset($data['submission_key']) ? strtolower($data['submission_key']) : null;
            $actorQuery = User::query();
            $cashier = ($key === null ? $actorQuery->sharedLock() : $actorQuery->lockForUpdate())->findOrFail($cashier->id);
            abort_unless($cashier->isActiveStaff() && in_array($cashier->role, User::OFFICE_ROLES, true), 403);

            $hash = $key === null ? null : $this->submissionHash($data);
            if ($key !== null) {
                /** @var Order|null $existing */
                $existing = $cashier->orders()->where('submission_key', $key)->first();
                if ($existing) {
                    if ($existing->submission_hash !== $hash) {
                        throw new ConflictHttpException('This submission key has already been used for different order details.');
                    }

                    return $existing->load('items.menuItem');
                }
            }

            $table = null;
            if ($data['order_type'] === 'dine_in') {
                [$tableId, $expected, $revision] = explode(':', $data['table_selection']);
                $id = filter_var($tableId, FILTER_VALIDATE_INT);
                $statusRevision = filter_var($revision, FILTER_VALIDATE_INT);
                if ($id === false || $statusRevision === false) {
                    throw ValidationException::withMessages(['table_selection' => 'Choose a table from the current list.']);
                }

                $table = RestaurantTable::query()->lockForUpdate()->find($id);
                if (! $table || $table->status === RestaurantTable::INACTIVE) {
                    throw ValidationException::withMessages(['table_selection' => 'This table is unavailable. Choose another table.']);
                }

                $this->tables->assertCurrent($table, $expected, $statusRevision, 'table_selection');

                if ($table->activeOrders()->exists()) {
                    throw ValidationException::withMessages(['table_selection' => 'This table already has an active order. Close it before starting another.']);
                }
            }

            $calculator = new OrderCalculator;
            $details = [];
            foreach ($data['items'] as $line) {
                $menuItem = MenuItem::query()->lockForUpdate()->findOrFail($line['menu_item_id']);
                $menuItem->setRelation('category', $menuItem->category()->sharedLock()->firstOrFail());
                if (! $menuItem->isOrderable()) {
                    throw new InvalidArgumentException($menuItem->name.' is unavailable.');
                }

                $variant = null;
                if (! empty($line['variant_id'])) {
                    $variant = $menuItem->variants()->find($line['variant_id']);
                    if (! $variant) {
                        throw new InvalidArgumentException('Select an available size for '.$menuItem->name.'.');
                    }
                }

                $calculator->addItem($menuItem->id, (int) $line['quantity'], (float) ($variant?->price ?? $menuItem->price));
                $details[] = [
                    'menu_item_name' => $menuItem->name,
                    'variant_label' => $variant?->label,
                    'instructions' => $line['instructions'] ?? null,
                ];
            }

            if (! $details) {
                throw new InvalidArgumentException('An order must contain at least one item.');
            }

            $orderedAt = now();
            $order = Order::create([
                'user_id' => $cashier->id,
                'order_number' => 'ORD-'.RestaurantBusinessDay::local($orderedAt)->format('Ymd').'-'.Str::upper(Str::random(5)),
                'customer_count' => $data['customer_count'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                'order_type' => $data['order_type'],
                'restaurant_table_id' => $table?->id,
                'table_label' => $table?->label,
                'notes' => $data['notes'] ?? null,
                'subtotal' => $calculator->getSubtotal(),
                'discount_amount' => 0,
                'total_amount' => $calculator->getTotal(),
                'status' => 'pending',
                'ordered_at' => $orderedAt,
                'submission_key' => $key,
                'submission_hash' => $hash,
            ]);
            foreach ($calculator->getLines() as $index => $line) {
                $order->items()->create([...$line, ...$details[$index]]);
            }
            $this->logs->recordOrder($cashier, $order, 'order.created', 'Created '.$order->order_number, null);
            $this->revisions->advanceOrders($order);
            if ($table) {
                if ($table->status === RestaurantTable::OCCUPIED) {
                    $this->revisions->advance('tables');
                } else {
                    $this->tables->setStatus($table, $cashier, RestaurantTable::OCCUPIED);
                }
            }

            return $order->load('items.menuItem');
        }, attempts: 3);
    }

    private function submissionHash(array $data): string
    {
        return hash('sha256', json_encode([
            $data['order_type'],
            $data['table_selection'] ?? null,
            $data['customer_name'] ?? null,
            $data['notes'] ?? null,
            $data['payment_method'] ?? null,
            isset($data['amount_received']) ? (float) $data['amount_received'] : null,
            $data['reference_number'] ?? null,
            array_map(fn (array $line): array => [
                (int) $line['menu_item_id'],
                (int) $line['quantity'],
                empty($line['variant_id']) ? null : (int) $line['variant_id'],
                $line['instructions'] ?? null,
            ], $data['items']),
            ...array_filter([
                'customer_count' => isset($data['customer_count']) ? (string) (int) $data['customer_count'] : null,
                'card_network' => $data['card_network'] ?? null,
                'card_last_four' => $data['card_last_four'] ?? null,
            ], fn (?string $value): bool => $value !== null),
        ], JSON_THROW_ON_ERROR));
    }

    public function updateStatus(Order $order, string $status, User $user, string $expectedStatus, ?string $expectedPayment = null, ?OrderActionRequest $approval = null, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $status, $user, $expectedStatus, $expectedPayment, $approval, $reason): Order {
            $user = User::query()->sharedLock()->findOrFail($user->id);
            abort_unless($this->canSetStatus($user, $status), 403);

            $current = Order::lockForWorkflow($order->id, $user);
            if ($current->status !== $expectedStatus || ($status === 'cancelled' && $current->paymentState() !== $expectedPayment)) {
                throw new InvalidArgumentException('The order changed. Review its current status and payment before retrying.');
            }

            if ($status === 'cancelled' && ! $current->payment && QrPhCheckout::hasOpenIntent($current)) {
                throw new InvalidArgumentException('An older QR checkout is still open. Ask an administrator to reconcile it before cancelling this order.');
            }

            if (! in_array($status, $this->nextStatuses($current, $user), true)) {
                if (in_array($status, ['preparing', 'ready'], true) && $current->paymentState() !== 'paid') {
                    throw new InvalidArgumentException('The order must be paid before preparation starts.');
                }

                throw new InvalidArgumentException('Invalid order status transition.');
            }
            $current->update(['status' => $status]);
            $this->logs->recordOrder($user, $current, 'order.status_changed', $current->order_number.' changed to '.$status, $expectedStatus);
            if ($status === 'cancelled') {
                $this->logs->recordOrder($user, $current, 'order.voided', 'Voided '.$current->order_number, $expectedStatus, $user, [
                    'reason' => $approval?->details['reason'] ?? $reason,
                    'request_id' => $approval?->id,
                    'payment_status' => $current->paymentState(),
                ], $approval?->requested_by, $approval?->requester_name);
            }
            $this->notifications->statusChanged($current, $user, $expectedStatus);
            $this->revisions->advanceOrders($current);
            if ($current->restaurant_table_id !== null) {
                $this->revisions->advance('tables');
            }

            return $current;
        }, attempts: 3);
    }

    public function nextStatuses(Order $order, User $actor): array
    {
        $allowed = self::TRANSITIONS[$order->status] ?? [];

        return array_values(array_filter(
            $allowed,
            fn (string $status): bool => $this->canSetStatus($actor, $status)
                && (! in_array($status, ['preparing', 'ready'], true) || $order->paymentState() === 'paid'),
        ));
    }

    public function supportsCancellation(Order $order): bool
    {
        return in_array('cancelled', self::TRANSITIONS[$order->status] ?? [], true);
    }

    private function canSetStatus(User $actor, string $status): bool
    {
        $roles = match ($status) {
            'preparing', 'ready' => User::PREPARATION_ROLES,
            'completed' => User::OFFICE_ROLES,
            'cancelled' => ['admin', 'manager'],
            default => [],
        };

        return $actor->isActiveStaff() && in_array($actor->role, $roles, true);
    }

    public function statusHistory(Order $order): Collection
    {
        $descriptions = collect(array_keys(self::TRANSITIONS))
            ->mapWithKeys(fn (string $status): array => [$order->order_number.' changed to '.$status => $status]);

        /** @var EloquentCollection<int, ActivityLog> $events */
        $events = ActivityLog::with('user:id,name')->where('action', 'order.status_changed')->whereIn('description', $descriptions->keys())
            ->where(fn ($query) => $query->where('order_id', $order->id)->orWhereNull('order_id'))
            ->oldest()->orderBy('id')->get(['user_id', 'actor_name', 'description', 'created_at']);

        return collect([['status' => 'pending', 'at' => $order->ordered_at, 'actor' => $order->cashier->name, 'detail' => 'Order created']])->concat(
            $events->map(fn (ActivityLog $event): array => [
                'status' => $descriptions[$event->description],
                'at' => $event->created_at,
                'actor' => $event->actor_name ?? $event->user?->name,
                'detail' => 'Marked '.$descriptions[$event->description],
            ]),
        );
    }
}
