<?php

namespace App\Services;

use App\Domain\Payments\{BankTransferPayment, CardPayment, CashPayment, EWalletPayment, PaymentMethodInterface, PaymentMethodType};
use App\Models\{Order, Payment, User};
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentService
{
    public function __construct(private ActivityLogService $logs) {}

    public function pay(Order $order, array $data, User $user): Payment
    {
        return DB::transaction(function () use ($order, $data, $user) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->payment) {
                throw new InvalidArgumentException('This order already has a payment record.');
            }

            if ($order->status === 'cancelled') {
                throw new InvalidArgumentException('Cancelled orders cannot be paid.');
            }

            $methodType = PaymentMethodType::tryFrom(strtolower(trim((string) ($data['payment_method'] ?? ''))));

            if ($methodType === null) {
                throw new InvalidArgumentException('Unsupported payment method.');
            }

            $processor = $this->resolveProcessor($methodType);
            $result = $processor->process(
                (float) $order->total_amount,
                (float) $data['amount_received'],
                $data['reference_number'] ?? null
            );

            if ($result['reference_number'] !== null) {
                $duplicate = Payment::where('payment_method', $methodType->value)
                    ->where('reference_number', $result['reference_number'])
                    ->where('status', 'paid')
                    ->exists();

                if ($duplicate) {
                    throw new InvalidArgumentException("This {$methodType->label()} reference/approval number has already been used.");
                }
            }

            $payment = $order->payment()->create([
                'payment_method' => $methodType->value,
                'amount_received' => $result['amount_received'],
                'change_amount' => $result['change_amount'],
                'reference_number' => $result['reference_number'],
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $this->logs->record(
                $user,
                'payment.completed',
                "{$methodType->label()} payment recorded for {$order->order_number}"
            );

            return $payment;
        });
    }

    private function resolveProcessor(PaymentMethodType $type): PaymentMethodInterface
    {
        return match ($type) {
            PaymentMethodType::Cash => new CashPayment(),
            PaymentMethodType::GCash,
            PaymentMethodType::Maya,
            PaymentMethodType::GrabPay,
            PaymentMethodType::ShopeePay,
            PaymentMethodType::QRPh => new EWalletPayment($type->label()),
            PaymentMethodType::CreditCard,
            PaymentMethodType::DebitCard => new CardPayment($type->label()),
            PaymentMethodType::BankTransfer => new BankTransferPayment($type->label()),
        };
    }
}
