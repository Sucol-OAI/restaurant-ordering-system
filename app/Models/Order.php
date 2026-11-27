<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'preparing', 'ready'];

    protected $fillable = [
        'user_id', 'order_number', 'customer_name', 'order_type', 'subtotal',
        'discount_amount', 'total_amount', 'status', 'ordered_at', 'restaurant_table_id',
        'table_label', 'notes', 'submission_key', 'submission_hash',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'ordered_at' => 'datetime',
    ];

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    /** Lock the order before reading its current payment state in a workflow transaction. */
    public static function lockForWorkflow(int $id): self
    {
        $order = static::query()->lockForUpdate()->findOrFail($id);
        $order->setRelation('payment', $order->payment()->lockForUpdate()->first());

        return $order;
    }

    public function paymentState(): string
    {
        return $this->payment?->status ?? 'unpaid';
    }
}
