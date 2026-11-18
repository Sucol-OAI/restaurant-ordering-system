<?php
namespace App\Services;
use App\Domain\Payments\{CashPayment,GCashPayment,PaymentMethodInterface}; use App\Models\{Order,Payment,User}; use Illuminate\Support\Facades\DB; use InvalidArgumentException;
class PaymentService {
 public function __construct(private ActivityLogService $logs){}
 public function pay(Order $order,array $data,User $user):Payment { return DB::transaction(function()use($order,$data,$user){$order=Order::whereKey($order->id)->lockForUpdate()->firstOrFail();if($order->payment)throw new InvalidArgumentException('This order already has a payment record.');if($order->status==='cancelled')throw new InvalidArgumentException('Cancelled orders cannot be paid.');$method=$this->method($data['payment_method']);$result=$method->process((float)$order->total_amount,(float)$data['amount_received'],$data['reference_number']??null);$payment=$order->payment()->create(['payment_method'=>$data['payment_method'],'amount_received'=>$result['amount_received'],'change_amount'=>$result['change_amount'],'reference_number'=>$result['reference_number'],'status'=>'paid','paid_at'=>now()]);$this->logs->record($user,'payment.completed','Payment recorded for '.$order->order_number);return $payment;});}
 private function method(string $type):PaymentMethodInterface {return match($type){'cash'=>new CashPayment(),'gcash'=>new GCashPayment(),default=>throw new InvalidArgumentException('Unsupported payment method.')};}
}
