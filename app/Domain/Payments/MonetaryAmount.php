<?php

namespace App\Domain\Payments;

final class MonetaryAmount
{
    /** Maximum value of the existing DECIMAL(10,2) columns. */
    public const MAX = 99999999.99;

    public static function isStorable(float $amount): bool
    {
        return is_finite($amount) && $amount >= 0 && $amount <= self::MAX && round($amount, 2) === $amount;
    }
}
