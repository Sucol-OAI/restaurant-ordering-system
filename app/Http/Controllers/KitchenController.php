<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\KitchenReportService;
use App\Services\OperationalReportPeriod;
use App\Services\OrderService;
use App\Services\RestaurantBusinessDay;
use App\Services\WorkspaceRevisionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class KitchenController extends Controller
{
    public function dashboard(Request $request, KitchenReportService $reports): View
    {
        $today = RestaurantBusinessDay::date();
        $preparedToday = $reports->summary($request->user(), new OperationalReportPeriod($today, $today));

        return view('restaurant.kitchen', ['onDashboard' => true, 'preparedToday' => $preparedToday]);
    }

    public function board(): View
    {
        return view('restaurant.kitchen', ['onDashboard' => false]);
    }

    public function index(Request $request, WorkspaceRevisionService $revisions): JsonResponse
    {
        return DB::transaction(function () use ($request, $revisions): JsonResponse {
            $version = $revisions->versions(['orders'])['orders'];
            $changed = $request->query('revision') !== $version;
            $data = ['revision' => $version, 'changed' => $changed, 'server_time' => now()->toIso8601String()];

            if ($changed) {
                $data['orders'] = $this->activeOrders()->orderBy('ordered_at')->orderBy('id')->get()
                    ->map($this->ticket(...));
            }

            return response()->json($data)->header('Cache-Control', 'no-store');
        });
    }

    public function show(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $active = $this->activeOrders()->findOrFail($order->id);
        if (! $request->expectsJson()) {
            return redirect()->route('kitchen.kds', ['order' => $order->order_number]);
        }

        return response()->json($this->ticket($active))
            ->header('Cache-Control', 'no-store');
    }

    public function prepare(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'ready'])],
            'expected_status' => ['required', Rule::in(['pending', 'preparing'])],
        ]);

        try {
            $current = $orders->updateStatus($order, $data['status'], $request->user(), $data['expected_status']);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409)->header('Cache-Control', 'no-store');
        }

        return response()->json(['order_number' => $current->order_number, 'status' => $current->status])
            ->header('Cache-Control', 'no-store');
    }

    private function activeOrders(): Builder
    {
        return Order::query()->select(['id', 'order_number', 'order_type', 'table_label', 'ordered_at', 'status', 'notes'])
            ->whereIn('status', Order::ACTIVE_STATUSES)
            ->withExists(['payment as has_paid' => fn ($query) => $query->where('status', 'paid')])
            ->with(['items' => fn ($query) => $query->leftJoin('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->select(['order_items.order_id', 'order_items.quantity', 'order_items.variant_label', 'order_items.instructions'])
                ->selectRaw('coalesce(order_items.menu_item_name, menu_items.name) as item_name')
                ->orderBy('order_items.id')]);
    }

    private function ticket(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'order_type' => $order->order_type,
            'table_label' => $order->table_label,
            'ordered_at' => $order->ordered_at->toIso8601String(),
            'status' => $order->status,
            'notes' => $order->notes,
            'can_start' => $order->status === 'pending' && $order->has_paid,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'name' => $item->item_name,
                'quantity' => $item->quantity,
                'variant' => $item->variant_label,
                'instructions' => $item->instructions,
            ]),
        ];
    }
}
