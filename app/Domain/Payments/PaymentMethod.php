<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

abstract class PaymentMethod implements PaymentMethodInterface
{
    protected function ensureCovered(float $total, float $received): void
    {
        if (round($received, 2) < round($total, 2)) {
            throw new InvalidArgumentException('Payment amount is insufficient.');
        }
    }

    protected function ensureExactAmount(float $total, float $received, string $label): void
    {
        if (round($received, 2) !== round($total, 2)) {
            throw new InvalidArgumentException("{$label} payment must match the exact order total.");
        }
    }

    protected function requireReference(?string $referenceNumber, string $label): string
    {
        $trimmed = trim((string) $referenceNumber);

        if ($trimmed === '') {
            throw new InvalidArgumentException("{$label} is required.");
        }

        return $trimmed;
    }

    abstract public function process(float $total, float $amountReceived, ?string $referenceNumber = null): array;
}
