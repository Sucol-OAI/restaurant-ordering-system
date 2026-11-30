<?php

namespace App\Models;

use App\Domain\Payments\PaymentOption;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'payment_method', 'amount_received', 'change_amount',
        'reference_number', 'card_network', 'card_last_four', 'status', 'paid_at', 'refunded_at', 'recorded_by', 'recorded_by_name',
    ];

    protected $casts = ['amount_received' => 'decimal:2', 'change_amount' => 'decimal:2', 'paid_at' => 'datetime', 'refunded_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function cardProviderLabel(): string
    {
        return in_array($this->card_network, PaymentOption::from($this->payment_method)->banks(), true) ? 'Bank' : 'Network';
    }

    public function methodLabel(): string
    {
        return PaymentOption::from($this->payment_method)->label();
    }
}
