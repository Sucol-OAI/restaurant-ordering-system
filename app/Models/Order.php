<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string|null $submission_hash
 */
class Order extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'preparing', 'ready'];

    protected $fillable = [
        'user_id', 'order_number', 'customer_name', 'order_type', 'subtotal',
        'discount_amount', 'total_amount', 'status', 'ordered_at', 'restaurant_table_id',
        'table_label', 'notes', 'customer_count', 'submission_key', 'submission_hash',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'ordered_at' => 'datetime',
        'customer_count' => 'integer',
    ];

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->role === 'cashier' ? $query->where('orders.user_id', $user->id) : $query;
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $query = parent::resolveRouteBindingQuery($query, $value, $field);
        $user = request()->user();

        return $user ? $query->visibleTo($user) : $query;
    }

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
    public static function lockForWorkflow(int $id, ?User $actor = null): self
    {
        $order = static::query()->when($actor, fn (Builder $query) => $query->visibleTo($actor))->lockForUpdate()->findOrFail($id);
        $order->setRelation('payment', $order->payment()->lockForUpdate()->first());

        return $order;
    }

    public function paymentState(): string
    {
        return $this->payment?->status ?? 'unpaid';
    }
}
