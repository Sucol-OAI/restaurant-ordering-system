<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QrPhCheckout extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'order_id';

    protected $fillable = ['order_id', 'attempt_key', 'intent_id', 'amount_cents'];

    protected $casts = ['amount_cents' => 'integer'];

    /** The caller holds the order lock while checking whether a QR can still be paid. */
    public static function hasOpenIntent(Order $order): bool
    {
        return self::query()->whereKey($order->id)->whereNotNull('intent_id')->exists();
    }
}
