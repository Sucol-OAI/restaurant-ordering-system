<?php
namespace App\Domain\Payments;
use InvalidArgumentException;
abstract class PaymentMethod implements PaymentMethodInterface {
 protected function ensureCovered(float $total,float $received):void { if($received<$total) throw new InvalidArgumentException('Payment amount is insufficient.'); }
 abstract public function process(float $total,float $amountReceived,?string $referenceNumber=null):array;
}
