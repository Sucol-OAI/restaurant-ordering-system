<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\QrPhCheckout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderActionService
{
    public function __construct(
        private ActivityLogService $logs,
        private OrderService $orders,
        private WorkspaceRevisionService $revisions,
        private OrderNotificationService $notifications,
    ) {}

    public function submit(Order $order, User $actor, array $data): bool
    {
        return DB::transaction(function () use ($order, $actor, $data): bool {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            abort_unless($actor->isActiveStaff() && in_array($actor->role, User::OFFICE_ROLES, true), 403);

            $order = Order::lockForWorkflow($order->id, $actor);
            $action = $data['action'];
            $key = isset($data['submission_key']) ? strtolower($data['submission_key']) : null;
            if ($key && OrderActionRequest::whereBelongsTo($order)->where('action', $action)
                ->where('requested_by', $actor->id)->where('details->submission_key', $key)->exists()) {
                return false;
            }
            if (! $this->allowed($order, $action)) {
                throw new InvalidArgumentException('This action is unavailable for the current order or payment status.');
            }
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
                $expected = $this->expectedCash($order);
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
                'requester_name' => $actor->name, 'details' => $key ? $details + ['submission_key' => $key] : $details,
            ]);
            $this->logs->recordOrder($actor, $order, 'order.action_requested', OrderActionRequest::LABELS[$action].' requested for '.$order->order_number,
                $order->status, details: ['request_id' => $request->id, 'action' => $action] + $details);
            $this->revisions->advanceOrders($order);
            $this->notifications->approvalSubmitted($request, $order);

            return true;
        }, attempts: 3);
    }

    public function decide(OrderActionRequest $request, User $actor, bool $approve): void
    {
        DB::transaction(function () use ($request, $actor, $approve): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            abort_unless(OrderActionRequest::canReview($actor), 403);

            $order = Order::lockForWorkflow($request->order_id, $actor);
            $request = OrderActionRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'pending') {
                throw new InvalidArgumentException('This request has already been reviewed.');
            }
            $type = $request->action;
            $details = $request->details;
            unset($details['submission_key']);
            $previous = $order->status;
            $event = 'order.action_rejected';
            if ($approve) {
                if ($reason = $this->approvalBlocker($request, $order)) {
                    throw new InvalidArgumentException($reason);
                }

                $event = match ($type) {
                    'edit' => 'order.edited',
                    'refund' => 'payment.refunded',
                    'cash_discrepancy' => 'cash.discrepancy_recorded',
                    'void' => null,
                };
                if ($type === 'edit') {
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
            $this->notifications->approvalDecided($request, $order);
        }, attempts: 3);
    }

    public function availableActions(Order $order, User $actor): array
    {
        return array_filter(OrderActionRequest::LABELS, fn (string $action): bool => $this->allowed($order, $action)
            && ($action !== 'void' || $actor->role === 'cashier'), ARRAY_FILTER_USE_KEY);
    }

    public function approvalBlocker(OrderActionRequest $request, Order $order): ?string
    {
        if ($request->status !== 'pending') {
            return 'This request has already been reviewed.';
        }
        $details = $request->details;
        if (! $this->allowed($order, $request->action)
            || $order->status !== ($details['status'] ?? null)
            || $order->paymentState() !== ($details['payment_status'] ?? null)) {
            return 'The order or payment no longer qualifies. Reject this request to close it.';
        }

        return match ($request->action) {
            'edit' => $order->only(['customer_name', 'customer_count', 'notes']) !== ($details['before'] ?? null)
                || ! isset($details['after']) ? 'The order details changed. Reject this request and ask staff to submit a new one if needed.' : null,
            'refund' => (string) $order->total_amount !== (string) ($details['refund_amount'] ?? '')
                || $order->payment->payment_method !== ($details['payment_method'] ?? null)
                ? 'The refund amount or method changed. Reject this request to close it.' : null,
            'cash_discrepancy' => $this->expectedCash($order) !== ($details['expected_cents'] ?? null)
                ? 'The expected cash changed. Reject this request and ask staff to recount if needed.' : null,
            default => null,
        };
    }

    private function allowed(Order $order, string $action): bool
    {
        return match ($action) {
            'void' => $this->orders->supportsCancellation($order)
                && ($order->payment || ! ($order->qr_intent_open ?? QrPhCheckout::hasOpenIntent($order))),
            'edit' => in_array($order->status, Order::ACTIVE_STATUSES, true),
            'refund' => in_array($order->status, ['completed', 'cancelled'], true) && $order->paymentState() === 'paid',
            'cash_discrepancy' => in_array($order->paymentState(), ['paid', 'refunded'], true) && $order->payment->payment_method === 'cash',
            default => false,
        };
    }

    private function expectedCash(Order $order): int
    {
        $expected = (int) round(((float) $order->payment->amount_received - (float) $order->payment->change_amount) * 100);

        return $order->payment->status === 'refunded' ? $expected - (int) round((float) $order->total_amount * 100) : $expected;
    }
}
