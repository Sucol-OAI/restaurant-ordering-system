<?php
namespace App\Domain\Payments;
use InvalidArgumentException;
class GCashPayment extends PaymentMethod { public function process(float $total,float $amountReceived,?string $referenceNumber=null):array { $this->ensureCovered($total,$amountReceived); if(!$referenceNumber) throw new InvalidArgumentException('GCash reference number is required.'); if(round($amountReceived,2)!==round($total,2)) throw new InvalidArgumentException('GCash payment must match the exact order total.'); return ['amount_received'=>$amountReceived,'change_amount'=>0,'reference_number'=>$referenceNumber]; } }
