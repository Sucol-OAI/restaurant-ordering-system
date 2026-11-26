<?php

namespace App\Http\Controllers;

use App\Domain\Payments\PaymentMethodType;
use App\Http\Requests\MenuItemRequest;
use App\Models\{ActivityLog, Category, MenuItem, Order, OrderItem, Payment, User};
use App\Services\{ImageUploadService, OrderService, PaymentService};
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Throwable;

class RestaurantController extends Controller
{
    private const MENU_IMAGE_DIRECTORY = 'menu-items';

    public function dashboard()
    {
        $sales = (float) Payment::where('status', 'paid')
            ->whereDate('paid_at', today())
            ->selectRaw('COALESCE(SUM(amount_received - change_amount), 0) as net_sales')
            ->value('net_sales');

        $todayBreakdown = Payment::where('status', 'paid')
            ->whereDate('paid_at', today())
            ->selectRaw('payment_method, COUNT(*) as transaction_count, COALESCE(SUM(amount_received - change_amount), 0) as net_total')
            ->groupBy('payment_method')
            ->orderByDesc('net_total')
            ->get()
            ->map(function ($row) {
                $type = PaymentMethodType::tryFrom((string) $row->payment_method);

                return (object) [
                    'method' => $row->payment_method,
                    'label' => $type?->label() ?? strtoupper((string) $row->payment_method),
                    'group' => $type?->group() ?? 'Other',
                    'transaction_count' => (int) $row->transaction_count,
                    'net_total' => (float) $row->net_total,
                ];
            });

        return view('restaurant.dashboard', [
            'sales' => $sales,
            'orders' => Order::whereDate('ordered_at', today())->count(),
            'pending' => Order::whereIn('status', ['pending', 'preparing', 'ready'])->count(),
            'recent' => Order::with('payment', 'cashier')->latest()->take(8)->get(),
            'todayBreakdown' => $todayBreakdown,
        ]);
    }

    public function categories(Request $r)
    {
        $categories = Category::withCount('menuItems')
            ->when($r->search, fn($q) => $q->where('category_name', 'like', '%' . $r->search . '%'))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('restaurant.categories', compact('categories'));
    }

    public function saveCategory(Request $r)
    {
        $data = $r->validate([
            'category_name' => 'required|string|max:100|unique:categories,category_name',
            'description' => 'nullable|string',
        ]);

        Category::create($data);

        return back()->with('success', 'Category added.');
    }

    public function menu(Request $r)
    {
        $items = MenuItem::with('category')
            ->when($r->search, fn($q) => $q->where('name', 'like', '%' . $r->search . '%'))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $categories = Category::orderBy('category_name')->get();

        return view('restaurant.menu', compact('items', 'categories'));
    }

    public function saveMenu(MenuItemRequest $request, ImageUploadService $images): RedirectResponse
    {
        $data = $request->safe()->except('image');
        $data['is_available'] = $request->boolean('is_available');

        $images->save(new MenuItem, $data, $request->file('image'), 'image', self::MENU_IMAGE_DIRECTORY);

        return back()->with('success', 'Menu item added.');
    }

    public function updateMenu(MenuItemRequest $request, MenuItem $menuItem, ImageUploadService $images): RedirectResponse
    {
        $data = $request->safe()->except('image');

        $images->save($menuItem, $data, $request->file('image'), 'image', self::MENU_IMAGE_DIRECTORY);

        return back()->with('success', 'Menu item updated.');
    }

    public function toggleMenu(MenuItem $menuItem)
    {
        $menuItem->update(['is_available' => !$menuItem->is_available]);

        return back()->with('success', 'Menu availability updated.');
    }

    public function orders(Request $r)
    {
        $orders = Order::with('cashier', 'payment', 'items.menuItem')
            ->when($r->search, fn($q) => $q->where('order_number', 'like', '%' . $r->search . '%'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $menuItems = MenuItem::where('is_available', true)->orderBy('name')->get();
        $paymentGroups = PaymentMethodType::grouped();

        return view('restaurant.orders', compact('orders', 'menuItems', 'paymentGroups'));
    }

    public function createOrder(Request $r, OrderService $service)
    {
        $data = $r->validate([
            'customer_name' => 'nullable|string|max:120',
            'order_type' => ['required', Rule::in(['dine_in', 'takeout'])],
            'items' => 'required|array|min:1',
            'items.*.menu_item_id' => 'nullable|exists:menu_items,id',
            'items.*.quantity' => 'nullable|integer|min:1',
        ]);

        $data['items'] = array_values(array_filter($data['items'], fn($line) => !empty($line['menu_item_id'])));

        if (!$data['items']) {
            return back()->withInput()->withErrors(['items' => 'Select at least one menu item.']);
        }

        foreach ($data['items'] as $line) {
            if (empty($line['quantity']) || (int) $line['quantity'] < 1) {
                return back()->withInput()->withErrors(['items' => 'Each selected item needs a quantity of at least 1.']);
            }
        }

        try {
            $order = $service->create($data, $r->user());
            return redirect()->route('restaurant.orders')->with('success', 'Order ' . $order->order_number . ' created.');
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['order' => $e->getMessage()]);
        }
    }

    public function updateOrder(Request $r, Order $order, OrderService $service)
    {
        $data = $r->validate([
            'status' => ['required', Rule::in(['preparing', 'ready', 'completed', 'cancelled'])],
        ]);

        try {
            $service->updateStatus($order, $data['status'], $r->user());
            return back()->with('success', 'Order status updated.');
        } catch (Throwable $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }
    }

    public function pay(Request $r, Order $order, PaymentService $service)
    {
        $data = $r->validate([
            'payment_method' => ['required', Rule::in(PaymentMethodType::values())],
            'amount_received' => ['required', 'numeric', 'min:0.01'],
            'reference_number' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $service->pay($order, $data, $r->user());
            return back()->with('success', 'Payment recorded.');
        } catch (Throwable $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }
    }

    public function reports(Request $r)
    {
        $from = $r->input('from', today()->toDateString());
        $to = $r->input('to', today()->toDateString());
        $selectedMethod = $r->input('payment_method');

        if ($selectedMethod && !in_array($selectedMethod, PaymentMethodType::values(), true)) {
            $selectedMethod = null;
        }

        $basePaymentQuery = Payment::where('status', 'paid')
            ->whereBetween('paid_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->when($selectedMethod, fn($q) => $q->where('payment_method', $selectedMethod));

        $payments = (clone $basePaymentQuery)
            ->with('order.cashier')
            ->latest('paid_at')
            ->get();

        $totalSales = (float) $payments->sum(
            fn($p) => (float) $p->amount_received - (float) $p->change_amount
        );

        $methodBreakdown = Payment::where('status', 'paid')
            ->whereBetween('paid_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->when($selectedMethod, fn($q) => $q->where('payment_method', $selectedMethod))
            ->selectRaw('payment_method, COUNT(*) as transaction_count, COALESCE(SUM(amount_received - change_amount), 0) as net_total')
            ->groupBy('payment_method')
            ->orderByDesc('net_total')
            ->get()
            ->map(function ($row) {
                $type = PaymentMethodType::tryFrom((string) $row->payment_method);

                return (object) [
                    'method' => $row->payment_method,
                    'label' => $type?->label() ?? strtoupper((string) $row->payment_method),
                    'group' => $type?->group() ?? 'Other',
                    'transaction_count' => (int) $row->transaction_count,
                    'net_total' => (float) $row->net_total,
                ];
            });

        $best = OrderItem::selectRaw('menu_items.name as item_name, SUM(order_items.quantity) as quantity_sold, SUM(order_items.subtotal) as revenue')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.id', (clone $basePaymentQuery)->select('order_id'))
            ->groupBy('menu_items.name')
            ->orderByDesc('quantity_sold')
            ->get();

        $paymentMethods = PaymentMethodType::cases();

        return view('restaurant.reports', compact(
            'from',
            'to',
            'selectedMethod',
            'paymentMethods',
            'payments',
            'totalSales',
            'methodBreakdown',
            'best'
        ));
    }

    public function logs()
    {
        $logs = ActivityLog::with('user')->latest()->paginate(20);

        return view('restaurant.logs', compact('logs'));
    }

    public function users()
    {
        $users = User::latest()->paginate(15);

        return view('restaurant.users', compact('users'));
    }

    public function saveUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'manager', 'cashier'])],
        ]);

        $data['password'] = Hash::make($data['password']);
        User::create($data);

        return back()->with('success', 'Staff account created.');
    }

    public function toggleUser(User $user)
    {
        abort_if($user->is(request()->user()), 422, 'You cannot deactivate your own account.');
        $user->update(['status' => $user->status === 'active' ? 'inactive' : 'active']);

        return back()->with('success', 'Account status updated.');
    }

    public function receipt(Order $order)
    {
        $order->load(['items.menuItem', 'payment', 'cashier']);

        if (!$order->payment || !$order->payment->supportsPrintableReceipt()) {
            return redirect()
                ->route('restaurant.orders')
                ->withErrors(['payment' => 'Printable POS receipts are only available for Bank Transfer and Card payments.']);
        }

        return view('restaurant.receipt', compact('order'));
    }
}
