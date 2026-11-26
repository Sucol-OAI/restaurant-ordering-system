<?php

namespace App\Services;

use App\Domain\Orders\OrderCalculator;
use App\Models\{MenuItem, Order, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderService
{
    public function __construct(private ActivityLogService $logs) {}
    public function create(array $data, User $cashier): Order
    {
        return DB::transaction(function () use ($data, $cashier) {
            $calc = new OrderCalculator();
            $items = [];
            foreach ($data['items'] as $line) {
                $menu = MenuItem::whereKey($line['menu_item_id'])->lockForUpdate()->firstOrFail();
                if (!$menu->is_available) throw new InvalidArgumentException($menu->name . ' is unavailable.');
                $qty = (int)$line['quantity'];
                $calc->addItem($menu->id, $qty, (float)$menu->price);
                $items[] = [$menu, $qty];
            }
            if (!$items) throw new InvalidArgumentException('An order must contain at least one item.');
            $order = Order::create(['user_id' => $cashier->id, 'order_number' => 'ORD-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)), 'customer_name' => $data['customer_name'] ?? null, 'order_type' => $data['order_type'], 'subtotal' => $calc->getSubtotal(), 'discount_amount' => 0, 'total_amount' => $calc->getTotal(), 'status' => 'pending', 'ordered_at' => now()]);
            foreach ($calc->getLines() as $line) {
                $order->items()->create($line);
            }
            $this->logs->record($cashier, 'order.created', 'Created ' . $order->order_number);
            return $order->load('items.menuItem');
        });
    }
    public function updateStatus(Order $order, string $status, User $user): Order
    {
        $allowed = ['pending' => ['preparing', 'cancelled'], 'preparing' => ['ready', 'cancelled'], 'ready' => ['completed'], 'completed' => [], 'cancelled' => []];
        if (!in_array($status, $allowed[$order->status] ?? [], true)) throw new InvalidArgumentException('Invalid order status transition.');
        if ($status === 'preparing' && (!$order->payment || $order->payment->status !== 'paid')) throw new InvalidArgumentException('The order must be paid before preparation starts.');
        $order->update(['status' => $status]);
        $this->logs->record($user, 'order.status_changed', $order->order_number . ' changed to ' . $status);
        return $order;
    }
}
