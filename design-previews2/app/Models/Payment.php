<?php

namespace App\Models;

use App\Domain\Payments\PaymentMethodType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['order_id', 'payment_method', 'amount_received', 'change_amount', 'reference_number', 'status', 'paid_at'];

    protected $casts = ['amount_received' => 'decimal:2', 'change_amount' => 'decimal:2', 'paid_at' => 'datetime'];

    protected function paymentMethodLabel(): Attribute
    {
        return Attribute::get(fn(): string => PaymentMethodType::tryFrom((string) $this->payment_method)?->label()
            ?? strtoupper((string) $this->payment_method));
    }

    public function supportsPrintableReceipt(): bool
    {
        return PaymentMethodType::tryFrom((string) $this->payment_method)?->supportsPrintableReceipt() ?? false;
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
