<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

class ReferencedPayment extends PaymentMethod
{
    public function __construct(private PaymentOption $option) {}

    public function process(float $total, float $amountReceived, ?string $referenceNumber = null): array
    {
        $this->ensureCovered($total, $amountReceived);
        $referenceNumber = trim($referenceNumber ?? '');
        $label = $this->option->label();

        if ($referenceNumber === '') {
            throw new InvalidArgumentException($label.' reference number is required.');
        }
        if (round($amountReceived, 2) !== round($total, 2)) {
            throw new InvalidArgumentException($label.' payment must match the exact order total.');
        }

        return ['amount_received' => $amountReceived, 'change_amount' => 0, 'reference_number' => $referenceNumber];
    }
}
