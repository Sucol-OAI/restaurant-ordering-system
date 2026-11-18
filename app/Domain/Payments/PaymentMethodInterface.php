<?php
namespace App\Domain\Payments;
interface PaymentMethodInterface { public function process(float $total,float $amountReceived,?string $referenceNumber=null):array; }
