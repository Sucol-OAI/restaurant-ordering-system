<?php

namespace App\Services;

use App\Domain\Payments\CashPayment;
use App\Domain\Payments\MonetaryAmount;
use App\Domain\Payments\PaymentMethodInterface;
use App\Domain\Payments\PaymentOption;
use App\Domain\Payments\ReferencedPayment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\QrPhCheckout;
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

            $order = Order::lockForWorkflow($order->id, $user);
            if ($order->payment) {
                throw new InvalidArgumentException('This order already has a payment record.');
            }
            if ($order->status === 'cancelled') {
                throw new InvalidArgumentException('Cancelled orders cannot be paid.');
            }
            $option = PaymentOption::tryFrom($data['payment_method'])
                ?? throw new InvalidArgumentException('Unsupported payment method.');
            if (! in_array($option, PaymentOption::checkoutCases(), true)) {
                throw new InvalidArgumentException('Unsupported payment method.');
            }
            $usesLocalQr = $option->usesLocalQr();
            if ($usesLocalQr && ($data['qr_receipt_confirmed'] ?? false) !== true) {
                throw new InvalidArgumentException('Verify that the funds were received before recording payment.');
            }
            if (QrPhCheckout::hasOpenIntent($order)) {
                throw new InvalidArgumentException('An older QR checkout is still open. Ask an administrator to reconcile it before recording another payment.');
            }

            $total = (float) $order->total_amount;
            $tender = $usesLocalQr ? $order->total_amount : $data['amount_received'];
            if (! is_numeric($tender) || (float) $tender < 0.01 || ! MonetaryAmount::isStorable((float) $tender) || ! MonetaryAmount::isStorable($total)) {
                throw new InvalidArgumentException('The payment amount is outside the supported monetary range or precision.');
            }

            $cardNetwork = $option->isCard() ? ($data['card_network'] ?? null) : null;
            $cardLastFour = $option->isCard() ? ($data['card_last_four'] ?? null) : null;
            if ($option->isCard() && ! in_array($cardNetwork, $option->banks(), true)) {
                throw new InvalidArgumentException('Select the issuing bank for this card type.');
            }
            if ($cardLastFour !== null && ! preg_match('/\A[0-9]{4}\z/', $cardLastFour)) {
                throw new InvalidArgumentException('Enter only the last four digits shown on the terminal.');
            }

            $result = $usesLocalQr
                ? ['amount_received' => $order->total_amount, 'change_amount' => 0, 'reference_number' => null]
                : $this->method($option)->process($total, (float) $tender, $data['reference_number'] ?? null);
            if (! MonetaryAmount::isStorable($result['amount_received']) || ! MonetaryAmount::isStorable($result['change_amount'])) {
                throw new InvalidArgumentException('The calculated payment or change exceeds the supported amount.');
            }

            return $this->record($order, $user, [
                'payment_method' => $data['payment_method'],
                'amount_received' => $result['amount_received'],
                'change_amount' => $result['change_amount'],
                'reference_number' => $result['reference_number'],
                'card_network' => $cardNetwork,
                'card_last_four' => $cardLastFour,
                'status' => 'paid',
                'paid_at' => now(),
                'recorded_by' => $user->id,
                'recorded_by_name' => $user->name,
            ]);
        }, attempts: 3);
    }

    private function record(Order $order, User $user, array $attributes): Payment
    {
        $payment = $order->payment()->create($attributes);
        $this->logs->recordOrder($user, $order, 'payment.completed', 'Payment recorded for '.$order->order_number, $order->status);
        $this->notifications->paymentSaved($order, $user);
        $this->revisions->advanceOrders($order);

        return $payment;
    }

    private function method(PaymentOption $option): PaymentMethodInterface
    {
        return match ($option) {
            PaymentOption::Cash => new CashPayment,
            default => new ReferencedPayment($option),
        };
    }
}
