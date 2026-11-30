<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderActionService
{
    public function __construct(
        private ActivityLogService $logs,
        private OrderService $orders,
        private WorkspaceRevisionService $revisions,
    ) {}

    public function submit(Order $order, User $actor, array $data): void
    {
        DB::transaction(function () use ($order, $actor, $data): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            abort_unless($actor->isActiveStaff() && in_array($actor->role, User::OFFICE_ROLES, true), 403);

            $order = Order::lockForWorkflow($order->id, $actor);
            $action = $data['action'];
            $this->checkState($order, $action);
            if (OrderActionRequest::whereBelongsTo($order)->where('action', $action)->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('This action already has a pending request.');
            }

            $details = ['reason' => $data['reason'], 'status' => $order->status, 'payment_status' => $order->paymentState()];
            if ($action === 'edit') {
                $details['before'] = $order->only(['customer_name', 'customer_count', 'notes']);
                $details['after'] = [
                    'customer_name' => $data['customer_name'] ?? null,
                    'customer_count' => (int) $data['customer_count'],
                    'notes' => $data['notes'] ?? null,
                ];
                if ($details['before'] === $details['after']) {
                    throw new InvalidArgumentException('Enter at least one change to the order details.');
                }
            } elseif ($action === 'cash_discrepancy') {
                $expected = (int) round(((float) $order->payment->amount_received - (float) $order->payment->change_amount) * 100);
                if ($order->payment->status === 'refunded') {
                    $expected -= (int) round((float) $order->total_amount * 100);
                }
                $counted = (int) round((float) $data['counted_amount'] * 100);
                if ($expected === $counted) {
                    throw new InvalidArgumentException('The counted cash matches the expected cash.');
                }

                $details += ['expected_cents' => $expected, 'counted_cents' => $counted, 'difference_cents' => $counted - $expected];
                $latest = ActivityLog::where('order_id', $order->id)->where('action', 'cash.discrepancy_recorded')->latest('id')->first();
                if ($latest?->action_details['counted_cents'] === $counted && $latest->action_details['expected_cents'] === $expected) {
                    throw new InvalidArgumentException('This cash count was already recorded.');
                }
            } elseif ($action === 'refund') {
                $details['refund_amount'] = $order->total_amount;
                $details['payment_method'] = $order->payment->payment_method;
            }
            $request = OrderActionRequest::create([
                'order_id' => $order->id, 'action' => $action, 'requested_by' => $actor->id,
                'requester_name' => $actor->name, 'details' => $details,
            ]);
            $this->logs->recordOrder($actor, $order, 'order.action_requested', OrderActionRequest::LABELS[$action].' requested for '.$order->order_number,
                $order->status, details: ['request_id' => $request->id, 'action' => $action] + $details);
            $this->revisions->advanceOrders($order);
        }, attempts: 3);
    }

    public function decide(OrderActionRequest $request, User $actor, bool $approve): void
    {
        DB::transaction(function () use ($request, $actor, $approve): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            abort_unless($actor->isActiveStaff() && in_array($actor->role, ['admin', 'manager'], true), 403);

            $order = Order::lockForWorkflow($request->order_id, $actor);
            $request = OrderActionRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'pending') {
                throw new InvalidArgumentException('This request has already been reviewed.');
            }
            $type = $request->action;
            $details = $request->details;
            $previous = $order->status;
            $event = 'order.action_rejected';
            if ($approve) {
                $this->checkState($order, $type);
                if ($order->status !== $details['status'] || $order->paymentState() !== $details['payment_status']) {
                    throw new InvalidArgumentException('The order or payment changed. Reject this request and submit a new one.');
                }

                $event = match ($type) {
                    'edit' => 'order.edited',
                    'refund' => 'payment.refunded',
                    'cash_discrepancy' => 'cash.discrepancy_recorded',
                    'void' => null,
                };
                if ($type === 'edit') {
                    if ($order->only(['customer_name', 'customer_count', 'notes']) !== $details['before']) {
                        throw new InvalidArgumentException('The order details changed. Submit a new request.');
                    }
                    $order->update($details['after']);
                } elseif ($type === 'refund') {
                    // Record a full refund already verified by the supervisor with the original method.
                    $order->payment->update(['status' => 'refunded', 'refunded_at' => now()]);
                } elseif ($type === 'void') {
                    $this->orders->updateStatus($order, 'cancelled', $actor, $details['status'], $details['payment_status'], $request);
                }
            }
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $actor->id, 'decided_at' => now()]);
            if ($event !== null) {
                $this->logs->recordOrder($actor, $order, $event, OrderActionRequest::LABELS[$type].($approve ? ' approved for ' : ' rejected for ').$order->order_number,
                    $previous, $actor, ['request_id' => $request->id, 'action' => $type] + $details, $request->requested_by, $request->requester_name);
                $this->revisions->advanceOrders($order);
            }
        }, attempts: 3);
    }

    public function availableActions(Order $order, User $actor): array
    {
        return array_filter(OrderActionRequest::LABELS, fn (string $action): bool => $this->allowed($order, $action)
            && ($action !== 'void' || $actor->role === 'cashier'), ARRAY_FILTER_USE_KEY);
    }

    private function checkState(Order $order, string $action): void
    {
        if (! $this->allowed($order, $action)) {
            throw new InvalidArgumentException('This action is unavailable for the current order or payment status.');
        }
    }

    private function allowed(Order $order, string $action): bool
    {
        return match ($action) {
            'void' => in_array($order->status, Order::ACTIVE_STATUSES, true),
            'edit' => in_array($order->status, Order::ACTIVE_STATUSES, true),
            'refund' => in_array($order->status, ['completed', 'cancelled'], true) && $order->paymentState() === 'paid',
            'cash_discrepancy' => in_array($order->paymentState(), ['paid', 'refunded'], true) && $order->payment->payment_method === 'cash',
            default => false,
        };
    }
}
