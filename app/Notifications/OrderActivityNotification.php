<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Notification;

class OrderActivityNotification extends Notification
{
    public function __construct(private Order $order, private string $kind) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'order_type' => $this->order->order_type,
            'table_label' => $this->order->table_label,
            'event' => $this->kind === 'eligible' ? 'payment.completed' : 'order.status_changed',
            'kind' => $this->kind,
            'status' => $this->order->status,
        ];
    }
}
