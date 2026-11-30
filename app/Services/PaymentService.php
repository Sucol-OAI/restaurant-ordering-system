<?php

namespace App\Services;

use App\Domain\Payments\CashPayment;
use App\Domain\Payments\GCashPayment;
use App\Domain\Payments\MonetaryAmount;
use App\Domain\Payments\PaymentMethodInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentService
{
    public function __construct(
        private ActivityLogService $logs,
        private OrderNotificationService $notifications,
        private WorkspaceRevisionService $revisions,
    ) {}

    public function pay(Order $order, array $data, User $user): Payment
    {
        return DB::transaction(function () use ($order, $data, $user): Payment {
            $user = User::query()->sharedLock()->findOrFail($user->id);
            abort_unless($user->isActiveStaff() && in_array($user->role, User::OFFICE_ROLES, true), 403);

            $order = Order::lockForWorkflow($order->id);
            if ($order->payment) {
                throw new InvalidArgumentException('This order already has a payment record.');
            }
            if ($order->status === 'cancelled') {
                throw new InvalidArgumentException('Cancelled orders cannot be paid.');
            }
            $total = (float) $order->total_amount;
            $tender = $data['amount_received'];
            if (! is_numeric($tender) || (float) $tender < 0.01 || ! MonetaryAmount::isStorable((float) $tender) || ! MonetaryAmount::isStorable($total)) {
                throw new InvalidArgumentException('The payment amount is outside the supported monetary range or precision.');
            }

            $method = $this->method($data['payment_method']);
            $result = $method->process($total, (float) $tender, $data['reference_number'] ?? null);
            if (! MonetaryAmount::isStorable($result['amount_received']) || ! MonetaryAmount::isStorable($result['change_amount'])) {
                throw new InvalidArgumentException('The calculated payment or change exceeds the supported amount.');
            }
            $payment = $order->payment()->create([
                'payment_method' => $data['payment_method'],
                'amount_received' => $result['amount_received'],
                'change_amount' => $result['change_amount'],
                'reference_number' => $result['reference_number'],
                'status' => 'paid',
                'paid_at' => now(),
            ]);
            $this->logs->recordOrder($user, $order, 'payment.completed', 'Payment recorded for '.$order->order_number, $order->status);
            $this->notifications->paymentSaved($order, $user);
            $this->revisions->advance('orders');

            return $payment;
        }, attempts: 3);
    }

    private function method(string $type): PaymentMethodInterface
    {
        return match ($type) {
            'cash' => new CashPayment,
            'gcash' => new GCashPayment,
            default => throw new InvalidArgumentException('Unsupported payment method.'),
        };
    }
}
