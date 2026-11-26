<?php

namespace App\Domain\Payments;

class BankTransferPayment extends PaymentMethod
{
    public function __construct(private readonly string $label = 'Bank Transfer') {}

    public function process(float $total, float $amountReceived, ?string $referenceNumber = null): array
    {
        $this->ensureCovered($total, $amountReceived);
        $this->ensureExactAmount($total, $amountReceived, $this->label);
        $reference = $this->requireReference($referenceNumber, "{$this->label} reference number");

        return [
            'amount_received' => round($amountReceived, 2),
            'change_amount' => 0.00,
            'reference_number' => $reference,
        ];
    }
}
