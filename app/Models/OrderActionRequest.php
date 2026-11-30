<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderActionRequest extends Model
{
    public const LABELS = [
        'void' => 'Void order',
        'edit' => 'Edit order details',
        'refund' => 'Record full refund',
        'cash_discrepancy' => 'Record cash discrepancy',
    ];

    protected $fillable = ['order_id', 'action', 'status', 'requested_by', 'requester_name', 'decided_by', 'decided_at', 'details'];

    protected $casts = ['details' => 'array', 'decided_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
