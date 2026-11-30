<?php

namespace App\Http\Controllers;

use App\Domain\Payments\MonetaryAmount;
use App\Domain\Payments\PaymentOption;
use App\Http\Requests\CreateOrderRequest;
use App\Http\Requests\MenuItemRequest;
use App\Models\AccountDeletionRequest;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\CustomerAnalyticsService;
use App\Services\ImageUploadService;
use App\Services\KitchenReportService;
use App\Services\OperationalReportPeriod;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\RestaurantBusinessDay;
use App\Services\RestaurantReadService;
use App\Services\StaffManagementService;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class RestaurantController extends Controller
{
    private const MENU_IMAGE_DIRECTORY = 'menu-items';

    public function __construct(private WorkspaceRevisionService $revisions) {}

    public function dashboard(Request $request, RestaurantReadService $reads, KitchenReportService $kitchen): View|RedirectResponse
    {
        if ($request->user()->isKitchenStaff()) {
            return redirect()->route('kitchen.dashboard');
        }

        abort_unless(in_array($request->user()->role, User::OFFICE_ROLES, true), 403);

        $data = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = RestaurantBusinessDay::date($data['day'] ?? null);
        $dashboard = $reads->dashboard($day, $request->user(), $request->query('period') === 'previous');

        if ($request->user()->role === 'cashier') {
            $filters = $request->validate($reads->orderFinderRules());
            $dashboard['mobileOrders'] = $reads->matchingOrders($request->user(), $filters)
                ->with('cashier', 'payment')->latest('ordered_at')->orderByDesc('id')
                ->paginate(12, ['*'], 'orders_page')->withQueryString()->fragment('mobile-order-finder');
        } else {
            $today = RestaurantBusinessDay::date();
            $dashboard['preparedToday'] = $kitchen->summary($request->user(), new OperationalReportPeriod($today, $today), includeItems: false)['orders'];
        }

        return view('restaurant.dashboard', $dashboard);
    }

    public function categories(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'assignment' => ['nullable', Rule::in(['assigned', 'empty'])],
            'sort' => ['nullable', Rule::in(['recent', 'name', 'count'])],
        ]);
        $categories = Category::withCount('menuItems')->with('menuItems')
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where('category_name', 'like', '%'.$value.'%'))
            ->when(($filters['assignment'] ?? '') === 'assigned', fn ($query) => $query->has('menuItems'))
            ->when(($filters['assignment'] ?? '') === 'empty', fn ($query) => $query->doesntHave('menuItems'));
        match ($filters['sort'] ?? 'recent') {
            'name' => $categories->orderBy('category_name'),
            'count' => $categories->orderByDesc('menu_items_count'),
            default => $categories->latest(),
        };
        $categories = $categories->orderBy('id')->paginate(10)->withQueryString();

        return view('restaurant.categories', compact('categories'));
    }

    private function categoryAttributes(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'category_name' => ['required', 'string', 'max:100', Rule::unique('categories')->ignore($category)],
            'description' => ['nullable', 'string'],
        ]);
    }

    public function saveCategory(Request $request): RedirectResponse
    {
        Category::create($this->categoryAttributes($request));

        return back()->with('success', 'Category added.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $category->update($this->categoryAttributes($request, $category));

        return back()->with('success', 'Category updated.');
    }

    public function toggleCategory(Category $category): RedirectResponse
    {
        DB::transaction(function () use ($category): void {
            $current = Category::lockForUpdate()->findOrFail($category->id);
            $current->update(['is_active' => ! $current->is_active]);
        });

        return back()->with('success', 'Category status updated.');
    }

    public function deleteCategory(Category $category): RedirectResponse
    {
        return DB::transaction(function () use ($category): RedirectResponse {
            $category = Category::lockForUpdate()->findOrFail($category->id);
            if ($category->menuItems()->exists()) {
                return back()->withErrors(['category' => 'Move the assigned menu items before deleting this category.']);
            }
            $category->delete();

            return back()->with('success', 'Category deleted.');
        });
    }

    public function menu(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'availability' => ['nullable', Rule::in(['1', '0'])],
            'sort' => ['nullable', Rule::in(['recent', 'name', 'price-asc', 'price-desc'])],
        ]);
        $items = MenuItem::with('category', 'variants')->withExists('orderItems')
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where('name', 'like', '%'.$value.'%'))
            ->when($filters['category'] ?? null, fn ($query, $value) => $query->where('category_id', $value))
            ->when(isset($filters['availability']), fn ($query) => $query->orderable($filters['availability'] === '1'));
        match ($filters['sort'] ?? 'recent') {
            'name' => $items->orderBy('name'),
            'price-asc' => $items->orderBy('price'),
            'price-desc' => $items->orderByDesc('price'),
            default => $items->latest(),
        };
        $items = $items->orderByDesc('id')->paginate(10)->withQueryString();
        $categories = Category::orderBy('category_name')->get();

        return view('restaurant.menu', compact('items', 'categories'));
    }

    public function saveMenu(MenuItemRequest $request, ImageUploadService $images): RedirectResponse
    {
        $this->persistMenu($request, $images, new MenuItem);

        return back()->with('success', 'Menu item added.');
    }

    public function updateMenu(MenuItemRequest $request, MenuItem $menuItem, ImageUploadService $images): RedirectResponse
    {
        $this->persistMenu($request, $images, $menuItem);

        return back()->with('success', 'Menu item updated.');
    }

    private function persistMenu(MenuItemRequest $request, ImageUploadService $images, MenuItem $menuItem): void
    {
        $data = $request->safe()->except(['image', 'variants', 'variants_present']);
        if (! $menuItem->exists) {
            $data['is_available'] = $request->boolean('is_available');
        }

        DB::transaction(function () use ($request, $images, $menuItem, $data): void {
            $previousName = $menuItem->exists ? MenuItem::lockForUpdate()->findOrFail($menuItem->id)->name : null;
            $images->save($menuItem, $data, $request->file('image'), 'image', self::MENU_IMAGE_DIRECTORY);
            if ($request->boolean('variants_present')) {
                $ids = collect($request->validated('variants', []))->map(
                    fn (array $variant) => $menuItem->variants()->updateOrCreate(['label' => $variant['label']], ['price' => $variant['price']])->id,
                );
                $menuItem->variants()->whereNotIn('id', $ids)->delete();
            }
            if ($previousName !== null && $previousName !== $menuItem->name) {
                $owners = Order::query()->whereIn('status', Order::ACTIVE_STATUSES)
                    ->whereHas('items', fn ($items) => $items->where('menu_item_id', $menuItem->id)->whereNull('menu_item_name'))
                    ->distinct()->orderBy('user_id')->pluck('user_id');
                if ($owners->isNotEmpty()) {
                    $this->revisions->advanceOrderOwners($owners);
                }
            }
        });
    }

    public function toggleMenu(MenuItem $menuItem): RedirectResponse
    {
        DB::transaction(function () use ($menuItem): void {
            $item = MenuItem::lockForUpdate()->findOrFail($menuItem->id);
            $item->update(['is_available' => ! $item->is_available]);
        });

        return back()->with('success', 'Menu availability updated.');
    }

    public function deleteMenu(MenuItem $menuItem, ImageUploadService $images): RedirectResponse
    {
        return DB::transaction(function () use ($menuItem, $images): RedirectResponse {
            $item = MenuItem::lockForUpdate()->findOrFail($menuItem->id);
            if ($item->orderItems()->exists()) {
                return back()->withErrors(['menu' => 'Items linked to saved orders cannot be deleted.']);
            }
            $image = $item->image;
            $item->delete();
            DB::afterCommit(fn () => $images->delete($image, self::MENU_IMAGE_DIRECTORY));

            return back()->with('success', 'Menu item deleted.');
        });
    }

    public function orders(Request $request, OrderService $service, RestaurantReadService $reads, WorkspaceRevisionService $revisions): View|JsonResponse
    {
        $scope = $request->header('X-Workspace-Scope');
        if ($scope === 'order-details') {
            $request->validate(['order' => ['required', 'integer', 'min:1']]);

            $order = Order::visibleTo($request->user())->findOrFail($request->integer('order'));

            return $revisions->fragment($request, 'orders', function () use ($request, $service, $order): string {
                $order->refresh()->load('cashier', 'payment', 'items.menuItem');

                return view('restaurant.partials.order-dialog', [
                    'order' => $order,
                    'history' => $service->statusHistory($order),
                    'availableStatuses' => $service->nextStatuses($order, $request->user()),
                ])->render();
            });
        }
        if ($scope === 'orders' && $request->query('view') !== 'create') {
            if ($request->filled('order')) {
                $request->validate(['order' => ['required', 'integer', 'min:1']]);
                Order::visibleTo($request->user())->findOrFail($request->integer('order'), ['id']);
            }

            return $revisions->fragment($request, 'orders', fn (): string => $this->ordersView($request, $service, $reads)->fragments());
        }
        if ($request->query('view') === 'create') {
            $menuItems = MenuItem::with('category', 'variants')->orderBy('name')->get();
            $tables = RestaurantTable::withOccupancy()->orderBy('label')->get();

            $recentOrders = $request->user()->orders()->with('items.menuItem')
                ->latest('ordered_at')->orderByDesc('id')->limit(3)->get();

            return view('restaurant.create-order', compact('menuItems', 'tables', 'recentOrders'));
        }

        return $this->ordersView($request, $service, $reads);
    }

    private function ordersView(Request $request, OrderService $service, RestaurantReadService $reads): View
    {
        $filters = $request->validate([
            ...$reads->orderFinderRules(),
            'payment' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'method' => ['nullable', Rule::in(PaymentOption::cases())],
            'type' => ['nullable', Rule::in(['dine_in', 'takeout'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', Rule::in(['recent', 'oldest', 'total'])],
            'order' => ['nullable', 'integer', 'min:1'],
        ]);
        $orders = $reads->matchingOrders($request->user(), $filters, searchItems: true)->with('payment', 'items.menuItem')
            ->when(($filters['payment'] ?? '') === 'unpaid', fn ($query) => $query->doesntHave('payment'))
            ->when(($filters['payment'] ?? '') === 'paid', fn ($query) => $query->whereRelation('payment', 'status', 'paid'))
            ->when($filters['method'] ?? null, fn ($query, $value) => $query->whereRelation('payment', 'payment_method', $value))
            ->when($filters['type'] ?? null, fn ($query, $value) => $query->where('order_type', $value))
            ->when($filters['date'] ?? null, fn ($query, $value) => RestaurantBusinessDay::constrain($query, 'ordered_at', RestaurantBusinessDay::date($value)));
        match ($filters['sort'] ?? 'recent') {
            'oldest' => $orders->oldest('ordered_at'),
            'total' => $orders->orderByDesc('total_amount'),
            default => $orders->latest('ordered_at'),
        };
        $orders = $orders->orderByDesc('id')->paginate(12)->withQueryString();
        $counts = Order::visibleTo($request->user())->selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status');
        $selected = isset($filters['order'])
            ? Order::visibleTo($request->user())->with('cashier', 'payment', 'items.menuItem')->findOrFail($filters['order'])
            : null;

        $history = $selected ? $service->statusHistory($selected) : collect();

        return view('restaurant.orders', compact('orders', 'counts', 'selected', 'service', 'history'));
    }

    public function createOrder(CreateOrderRequest $request, OrderService $service): RedirectResponse
    {
        $data = $request->validated();
        $data['items'] = array_values(array_filter($data['items'], fn (array $line) => ! empty($line['menu_item_id'])));
        if (! $data['items'] || collect($data['items'])->contains(fn (array $line) => empty($line['quantity']))) {
            return back()->withInput()->withErrors(['items' => 'Select at least one menu item and enter a quantity for each selection.']);
        }

        try {
            $order = $service->create($data, $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['order' => $exception->getMessage()]);
        }

        $prepared = $request->safe()->only(['payment_method', 'amount_received', 'reference_number', 'card_network', 'card_last_four']);

        return redirect()->route('restaurant.orders', [
            'order' => $order->id,
            'action' => ! empty($prepared['payment_method']) ? 'pay' : null,
        ])
            ->with('prepared_payment', $prepared)
            ->with('order_submission_key', $order->submission_key)
            ->with('success', 'Order '.$order->order_number.' created.');
    }

    public function savedSubmission(Request $request): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'uuid']]);
        $order = $request->user()->orders()->where('submission_key', strtolower($data['key']))->firstOrFail(['id']);

        return response()->json(['destination' => route('restaurant.orders', ['order' => $order->id])])
            ->header('Cache-Control', 'no-store');
    }

    public function updateOrder(Request $request, Order $order, OrderService $service): RedirectResponse
    {
        $voiding = $request->input('status') === 'cancelled';
        abort_if($voiding && $request->user()->role === 'cashier', 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'ready', 'completed', 'cancelled'])],
            'expected_status' => ['required', Rule::in(Order::ACTIVE_STATUSES)],
            'void_reason' => ['exclude_unless:status,cancelled', 'required', 'string', 'max:500'],
            'current_password' => ['exclude_unless:status,cancelled', 'required', 'current_password'],
            'expected_payment_status' => ['required_if:status,cancelled', Rule::in(['unpaid', 'pending', 'paid', 'failed', 'refunded'])],
        ]);
        try {
            $service->updateStatus($order, $data['status'], $request->user(), $data['expected_status'], $data['expected_payment_status'] ?? null, reason: $data['void_reason'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with('success', 'Order status updated.');
    }

    public function pay(Request $request, Order $order, PaymentService $service): RedirectResponse|JsonResponse
    {
        $method = $request->input('payment_method');
        $option = is_string($method) ? PaymentOption::tryFrom($method) : null;
        $banks = $option?->banks() ?? [];
        $usesLocalQr = $option?->usesLocalQr() ?? false;
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(PaymentOption::checkoutCases())],
            'amount_received' => [Rule::excludeIf($usesLocalQr), 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.MonetaryAmount::MAX],
            'reference_number' => [Rule::excludeIf($usesLocalQr), 'nullable', 'string', 'max:100'],
            'qr_receipt_confirmed' => [Rule::excludeIf(! $usesLocalQr), 'accepted'],
            'card_network' => ['nullable', Rule::in($banks)],
            'card_last_four' => ['nullable', 'string', 'regex:/\A[0-9]{4}\z/'],
        ]);
        if ($usesLocalQr) {
            $data['qr_receipt_confirmed'] = $request->boolean('qr_receipt_confirmed');
        }

        try {
            $service->pay($order, $data, $request->user());
        } catch (InvalidArgumentException $exception) {
            if ($usesLocalQr && $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withInput()->withErrors(['payment' => $exception->getMessage()]);
        }

        if ($usesLocalQr) {
            $destination = route('restaurant.orders', ['order' => $order->id]);
            $request->session()->flash('success', 'Payment recorded.');

            if ($request->expectsJson()) {
                return response()->json([
                    'receipt' => route('restaurant.orders.receipt', $order),
                    'order' => $destination,
                ]);
            }

            return redirect()->to($destination);
        }

        return back()->with('success', 'Payment recorded.');
    }

    public function receipt(Order $order): Response
    {
        $order->load('cashier', 'payment', 'items.menuItem');
        abort_unless($order->payment?->status === 'paid' || $order->payment?->refunded_at, 404);

        return response()->view('restaurant.receipt', ['order' => $order, 'payment' => $order->payment])
            ->header('Cache-Control', 'private, no-store');
    }

    public function reports(Request $request, RestaurantReadService $reads, CustomerAnalyticsService $customers): View|Response
    {
        if ($request->query('section') === 'customers') {
            return $this->customerReport($request, $customers, false);
        }

        return DB::transaction(fn () => view('restaurant.reports', $this->reportData($request, $reads)));
    }

    public function printReports(Request $request, RestaurantReadService $reads, CustomerAnalyticsService $customers): Response
    {
        if ($request->query('section') === 'customers') {
            return $this->customerReport($request, $customers, true);
        }

        return DB::transaction(fn () => response()
            ->view('restaurant.reports', $this->reportData($request, $reads, printing: true))
            ->header('Cache-Control', 'private, no-store'));
    }

    private function customerReport(Request $request, CustomerAnalyticsService $customers, bool $printing): Response
    {
        $period = OperationalReportPeriod::fromFilters($request->validate(OperationalReportPeriod::rules()));
        if ($period->days() > OperationalReportPeriod::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Select 366 days or fewer.'])
                ->redirectTo(route('restaurant.reports', ['section' => 'customers']));
        }

        return DB::transaction(fn () => response()->view('restaurant.operational-reports', [
            'printing' => $printing, 'period' => $period,
            'types' => CustomerAnalyticsService::TYPES,
            'report' => $customers->report($request->user(), $period),
            'printDays' => OperationalReportPeriod::MAX_DAYS,
        ])->header('Cache-Control', 'private, no-store'));
    }

    private function reportData(Request $request, RestaurantReadService $reads, bool $printing = false): array
    {
        $actor = $request->user();
        $isAdmin = $actor->isAdmin();
        $creatorQuery = User::query()->where(function ($creators) use ($isAdmin): void {
            $creators->has('orders');
            if ($isAdmin) {
                $creators->orWhere(fn ($eligible) => $eligible->where('status', 'active')->whereIn('role', User::OFFICE_ROLES));
            }
        });
        $creatorRules = ['nullable', 'integer'];
        if ($isAdmin) {
            $creatorRules[] = Rule::exists(User::class, 'id')->where(
                fn ($query) => $query->whereIn('id', (clone $creatorQuery)->select('id')),
            );
        }
        $filters = $request->validate([
            'preset' => ['nullable', Rule::in(['custom', 'today', 'week', 'month', 'rolling'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'method' => ['nullable', Rule::in(PaymentOption::cases())],
            'status' => ['nullable', Rule::in(['pending', 'preparing', 'ready', 'completed', 'cancelled'])],
            'staff' => $creatorRules,
            'section' => ['nullable', Rule::in(['sales', 'menu', 'payments', 'history'])],
            'group' => ['nullable', Rule::in(['day', 'week', 'month'])],
            'chart' => ['nullable', Rule::in(['columns', 'line'])],
            'rank' => ['nullable', Rule::in(['popular', 'least', 'revenue'])],
            'payment_sort' => ['nullable', Rule::in(['latest', 'oldest', 'value'])],
        ]);

        $today = RestaurantBusinessDay::date();
        $from = $filters['from'] ?? $filters['to'] ?? $today->toDateString();
        $to = $filters['to'] ?? $from;
        if (($filters['preset'] ?? 'custom') !== 'custom') {
            $firstDay = match ($filters['preset']) {
                'week' => $today->copy()->startOfWeek(),
                'month' => $today->copy()->startOfMonth(),
                'rolling' => $today->copy()->subDays(6),
                default => $today,
            };
            [$from, $to] = [$firstDay->toDateString(), $today->toDateString()];
        }
        if ($actor->role === 'cashier') {
            unset($filters['staff']);
        }
        $reportOptions = array_filter($filters, fn ($value) => $value !== null) + [
            'section' => 'sales', 'group' => 'day', 'chart' => 'columns', 'rank' => 'popular', 'payment_sort' => 'latest',
        ];
        $paymentPage = $printing ? null : (filter_var($request->query('payment_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $historyPage = $printing ? null : (filter_var($request->query('history_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $report = $reads->report($from, $to, $reportOptions, $paymentPage, $historyPage, $actor);
        $staff = $creatorQuery->when($actor->role === 'cashier', fn ($query) => $query->whereKey($actor->id))
            ->when($printing, fn ($query) => $query->whereKey($reportOptions['staff'] ?? 0))
            ->orderBy('name')->get(['id', 'name', 'role']);

        return $report + compact('from', 'to', 'staff', 'reportOptions', 'isAdmin', 'printing');
    }

    public function logs(Request $request, RestaurantReadService $reads): View
    {
        $isAdmin = $request->user()->isAdmin();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'event' => ['nullable', 'string', 'max:100'],
            'actor' => $isAdmin ? ['nullable', 'integer', 'exists:users,id'] : ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $activity = ActivityLog::when(! $isAdmin, fn ($query) => $query->whereIn('action', ActivityLog::SERVICE_ACTIONS));
        $labelAction = isset($filters['search']) ? ActivityLog::actionForLabel($filters['search']) : null;
        $logs = (clone $activity)->with('user')
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where(
                fn ($match) => $match->where('description', 'like', '%'.$value.'%')
                    ->orWhere('action', 'like', '%'.$value.'%')
                    ->orWhereRelation('user', 'name', 'like', '%'.$value.'%')
                    ->orWhere('actor_name', 'like', '%'.$value.'%')
                    ->orWhere('initiator_name', 'like', '%'.$value.'%')
                    ->orWhere('authorizer_name', 'like', '%'.$value.'%')
                    ->when($labelAction, fn ($match, $action) => $match->orWhere('action', $action)),
            ))
            ->when($filters['event'] ?? null, fn ($query, $value) => $query->where('action', $value))
            ->when($filters['actor'] ?? null, fn ($query, $value) => $query->where(fn ($staff) => $staff->where('user_id', $value)
                ->orWhere('actor_id', $value)->orWhere('initiator_id', $value)->orWhere('authorizer_id', $value)))
            ->when($filters['date'] ?? null, fn ($query, $value) => RestaurantBusinessDay::constrain($query, 'created_at', RestaurantBusinessDay::date($value)))
            ->when($filters['from'] ?? null, fn ($query, $value) => $query->where('created_at', '>=', RestaurantBusinessDay::startUtc(RestaurantBusinessDay::date($value))))
            ->when($filters['to'] ?? null, fn ($query, $value) => $query->where('created_at', '<', RestaurantBusinessDay::nextStartUtc(RestaurantBusinessDay::date($value))))
            ->latest()->orderByDesc('id')->paginate(20)->withQueryString();
        $staff = User::when(! $isAdmin, fn ($query) => $query->whereIn('id', (clone $activity)->select('user_id')))
            ->orderBy('name')->get(['id', 'name']);
        $events = (clone $activity)->distinct()->orderBy('action')->pluck('action');
        $orderNumbers = $reads->activityOrderNumbers($logs->getCollection());
        $orderIds = Order::whereIn('order_number', $orderNumbers->values()->unique())->pluck('id', 'order_number');
        $activityCount = (clone $activity)->count();
        $today = RestaurantBusinessDay::constrain(clone $activity, 'created_at', RestaurantBusinessDay::date())->toBase()
            ->selectRaw('COUNT(*) AS activity_count, COUNT(DISTINCT COALESCE(actor_id, user_id)) AS staff_count')->first();
        $todayCount = (int) $today->activity_count;
        $todayStaffCount = (int) $today->staff_count;

        return view('restaurant.logs', compact('logs', 'staff', 'events', 'orderNumbers', 'orderIds', 'activityCount', 'todayCount', 'todayStaffCount', 'filters'));
    }

    public function users(Request $request): View
    {
        $canManageStaff = $request->user()->isAdmin();
        $roles = $canManageStaff ? User::ROLE_LABELS : ['cashier' => 'Cashier'];
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', Rule::in(array_keys($roles))],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort' => ['nullable', Rule::in(['recent', 'name', 'role'])],
        ]);
        $users = User::withCount('orders')
            ->when($canManageStaff, fn ($query) => $query->withExists(['activityLogs', 'attributedActivity', 'deletionRequests', 'deletionResolutions']),
                fn ($query) => $query->where('role', 'cashier'))
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where(
                fn ($match) => $match->where('name', 'like', '%'.$value.'%')->orWhere('email', 'like', '%'.$value.'%'),
            ))
            ->when($filters['role'] ?? null, fn ($query, $value) => $query->where('role', $value))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value));
        match ($filters['sort'] ?? 'recent') {
            'name' => $users->orderBy('name'),
            'role' => $users->orderBy('role')->orderBy('name'),
            default => $users->latest(),
        };
        $users = $users->orderByDesc('id')->paginate(15)->withQueryString();

        $deletionPendingCount = $canManageStaff ? AccountDeletionRequest::query()->actionableBy($request->user())->count() : 0;

        return view('restaurant.users', compact('users', 'canManageStaff', 'roles', 'deletionPendingCount'));
    }

    public function saveUser(Request $request, StaffManagementService $staff): RedirectResponse
    {
        $staff->create($request->user(), fn (User $actor): array => $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => $actor->isAdmin() ? ['required', Rule::in(array_keys(User::ROLE_LABELS))] : ['sometimes', Rule::in(['cashier'])],
            'status' => ['prohibited'],
            'permissions' => ['prohibited'],
            'privileges' => ['prohibited'],
        ]));

        return back()->with('success', 'Staff account created.');
    }

    public function updateUser(Request $request, User $user, StaffManagementService $staff): RedirectResponse
    {
        $error = $staff->update($request->user(), $user, function (User $actor, User $account) use ($request): array {
            $isAdmin = $actor->isAdmin();

            return $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => $isAdmin ? ['required', 'email', Rule::unique('users')->ignore($account)] : ['prohibited'],
                'role' => $isAdmin ? ['required', Rule::in(array_keys(User::ROLE_LABELS))] : ['prohibited'],
                'password' => ['prohibited'],
                'status' => ['prohibited'],
                'permissions' => ['prohibited'],
                'privileges' => ['prohibited'],
            ]);
        });

        return $error === null ? back()->with('success', 'Staff account updated.') : back()->withErrors(['staff' => $error]);
    }

    public function toggleUser(Request $request, User $user, StaffManagementService $staff): RedirectResponse
    {
        $status = $staff->toggleStatus($request->user(), $user,
            fn (): string => $request->validate(['expected_status' => ['required', Rule::in(['active', 'inactive'])]])['expected_status']);

        return back()->with('success', $status === 'active' ? 'Staff account activated. A fresh sign-in is required.' : 'Staff account deactivated. Existing sessions were signed out.');
    }

    public function resetStaffPassword(User $user): RedirectResponse
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('success', __($status))
            : back()->withErrors(['staff' => __($status)]);
    }

    public function deleteUser(Request $request, User $user, StaffManagementService $staff): RedirectResponse
    {
        $error = $staff->delete($request->user(), $user);

        return $error === null ? back()->with('success', 'Staff account deleted.') : back()->withErrors(['staff' => $error]);
    }
}
