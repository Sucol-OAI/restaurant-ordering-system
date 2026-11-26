<?php

namespace App\Domain\Payments;

class CashPayment extends PaymentMethod
{
    public function process(float $total, float $amountReceived, ?string $referenceNumber = null): array
    {
        $this->ensureCovered($total, $amountReceived);

        return [
            'amount_received' => round($amountReceived, 2),
            'change_amount' => round($amountReceived - $total, 2),
            'reference_number' => null,
        ];
    }
}
