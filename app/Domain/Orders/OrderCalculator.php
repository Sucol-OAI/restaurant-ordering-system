<?php

namespace App\Domain\Orders;

use App\Domain\Payments\MonetaryAmount;
use InvalidArgumentException;

class OrderCalculator
{
    /** Maximum value of the existing MySQL unsigned integer quantity. */
    public const MAX_QUANTITY = 4294967295;

    private array $lines = [];

    private float $subtotal = 0.0;

    public function addItem(int $menuItemId, int $quantity, float $unitPrice): void
    {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY || ! MonetaryAmount::isStorable($unitPrice)) {
            throw new InvalidArgumentException('Quantity and price must be valid.');
        }

        $lineSubtotal = round($quantity * $unitPrice, 2);
        if (! MonetaryAmount::isStorable($lineSubtotal)) {
            throw new InvalidArgumentException('An order line exceeds the maximum supported amount.');
        }

        $subtotal = round($this->subtotal + $lineSubtotal, 2);
        if (! MonetaryAmount::isStorable($subtotal)) {
            throw new InvalidArgumentException('The order total exceeds the maximum supported amount.');
        }

        $this->lines[] = ['menu_item_id' => $menuItemId, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'subtotal' => $lineSubtotal];
        $this->subtotal = $subtotal;
    }

    public function getLines(): array
    {
        return $this->lines;
    }

    public function getSubtotal(): float
    {
        return $this->subtotal;
    }

    public function getTotal(): float
    {
        return $this->getSubtotal();
    }
}
