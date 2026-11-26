<?php
namespace App\Domain\Orders;
use InvalidArgumentException;
class OrderCalculator {
 private array $lines=[];
 public function addItem(int $menuItemId,int $quantity,float $unitPrice):void { if($quantity<1||$unitPrice<0) throw new InvalidArgumentException('Quantity and price must be valid.'); $this->lines[]=['menu_item_id'=>$menuItemId,'quantity'=>$quantity,'unit_price'=>$unitPrice,'subtotal'=>round($quantity*$unitPrice,2)]; }
 public function getLines():array{return $this->lines;}
 public function getSubtotal():float{return round(array_sum(array_column($this->lines,'subtotal')),2);}
 public function getTotal():float{return $this->getSubtotal();}
}
