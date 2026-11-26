<?php

namespace App\Domain\Payments;

class CardPayment extends PaymentMethod
{
    public function __construct(private readonly string $cardLabel = 'Card') {}

    public function process(float $total, float $amountReceived, ?string $referenceNumber = null): array
    {
        $this->ensureCovered($total, $amountReceived);
        $this->ensureExactAmount($total, $amountReceived, $this->cardLabel);
        $approvalCode = $this->requireReference($referenceNumber, "{$this->cardLabel} approval code");

        return [
            'amount_received' => round($amountReceived, 2),
            'change_amount' => 0.00,
            'reference_number' => $approvalCode,
        ];
    }
}
