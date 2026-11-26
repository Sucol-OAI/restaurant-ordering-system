<?php

namespace App\Domain\Payments;

class EWalletPayment extends PaymentMethod
{
    public function __construct(private readonly string $providerLabel = 'E-Wallet') {}

    public function process(float $total, float $amountReceived, ?string $referenceNumber = null): array
    {
        $this->ensureCovered($total, $amountReceived);
        $this->ensureExactAmount($total, $amountReceived, $this->providerLabel);
        $reference = $this->requireReference($referenceNumber, "{$this->providerLabel} reference number");

        return [
            'amount_received' => round($amountReceived, 2),
            'change_amount' => 0.00,
            'reference_number' => $reference,
        ];
    }
}
