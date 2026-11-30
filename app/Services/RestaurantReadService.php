<?php

namespace App\Services;

use App\Domain\Payments\PaymentOption;
use App\Models\ActivityLog;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class RestaurantReadService
{
    public function orderFinderRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([...Order::ACTIVE_STATUSES, 'completed', 'cancelled'])],
        ];
    }

    /** @param array{search?: ?string, status?: ?string} $filters */
    public function matchingOrders(User $actor, array $filters, bool $searchItems = false): Builder
    {
        $orders = Order::visibleTo($actor);
        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $orders->where(function (Builder $match) use ($pattern, $searchItems): void {
                $match->where('order_number', 'like', $pattern)->orWhere('customer_name', 'like', $pattern);
                if ($searchItems) {
                    $match->orWhereHas('items', fn (Builder $item) => $item->where('menu_item_name', 'like', $pattern)
                        ->orWhere(fn (Builder $legacy) => $legacy->whereNull('menu_item_name')->whereRelation('menuItem', 'name', 'like', $pattern)))
                        ->orWhereRelation('cashier', 'name', 'like', $pattern);
                }
            });
        }

        return $orders->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status));
    }

    /** @param array{method?: string, status?: string, staff?: int|string, section: string, group: string, chart: string, rank: string, payment_sort: string} $options */
    public function report(string $from, string $to, array $options, ?int $paymentPage, ?int $historyPage, User $actor): array
    {
        abort_unless($actor->isActiveStaff() && in_array($actor->role, User::OFFICE_ROLES, true), 403);
        $isCashier = $actor->role === 'cashier';
        $firstDate = RestaurantBusinessDay::date($from);
        $lastDate = RestaurantBusinessDay::date($to);
        $paymentQuery = Payment::query()->join('orders', 'orders.id', '=', 'payments.order_id')
            ->when($options['method'] ?? null, fn (Builder $query, string $method) => $query->where('payments.payment_method', $method))
            ->when($options['status'] ?? null, fn (Builder $query, string $status) => $query->where('orders.status', $status))
            ->when($options['staff'] ?? null, fn (Builder $query, int|string $staff) => $query->where('orders.user_id', $staff));

        $paidPayments = $this->recordedSales(RestaurantBusinessDay::constrain(clone $paymentQuery, 'payments.paid_at', $firstDate, $lastDate));
        $paid = (clone $paidPayments)->when($isCashier, fn (Builder $query) => $query->where('orders.user_id', $actor->id));
        $refunds = RestaurantBusinessDay::constrain($paymentQuery, 'payments.refunded_at', $firstDate, $lastDate)
            ->when($isCashier, fn (Builder $query) => $query->where('orders.user_id', $actor->id))
            ->where('payments.status', 'refunded')->toBase()
            ->selectRaw('COUNT(*) AS refund_count, COALESCE(SUM(ROUND(orders.total_amount * 100)), 0) AS refund_cents')->first();
        $refundCount = (int) $refunds->refund_count;
        $refundValue = (int) $refunds->refund_cents / 100;

        $history = RestaurantBusinessDay::constrain(Order::visibleTo($actor), 'ordered_at', $firstDate, $lastDate)
            ->when($options['staff'] ?? null, fn (Builder $query, int|string $staff) => $query->where('orders.user_id', $staff))
            ->when($options['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($options['method'] ?? null, fn (Builder $query, string $method) => $query->whereRelation('payment', 'payment_method', $method));
        $customerOrders = (clone $history)->where('status', '!=', 'cancelled');
        $customers = (int) (clone $customerOrders)->sum('customer_count');
        $ordersWithoutCustomerCount = (clone $customerOrders)->whereNull('customer_count')->count();

        $servedOrders = (clone $customerOrders)->where('status', 'completed');
        $customersServed = (int) (clone $servedOrders)->sum('customer_count');
        $servedWithoutCount = $servedOrders->whereNull('customer_count')->count();
        $history->with(['payment:id,order_id,payment_method,status', 'cashier:id,name'])->latest('ordered_at')->orderByDesc('id');
        $historyColumns = ['id', 'order_number', 'user_id', 'ordered_at', 'order_type', 'customer_count', 'status', 'total_amount'];
        $historySize = 12;
        $historyCount = (clone $history)->count();
        $orderHistory = $historyPage === null
            ? $history->get($historyColumns)
            : $history->paginate($historySize, $historyColumns, 'history_page', min($historyPage, max(1, (int) ceil($historyCount / $historySize))), $historyCount)
                ->appends(['section' => 'history'] + $options + ['from' => $from, 'to' => $to])
                ->fragment('report-panel-history');

        $totals = $this->paymentTotals($paid, includeTender: ! $isCashier);
        $mixTotals = $isCashier
            ? $this->paymentTotals($paidPayments->where('payments.recorded_by', $actor->id), includeTender: true)
            : $totals;

        $paidCount = (int) $totals->sum('payment_count');
        $orderValue = $totals->sum('order_cents') / 100;
        ['points' => $trend, 'gaps' => $trendGaps] = $this->reportTrend(
            $totals->groupBy('payment_date')->map(fn (Collection $day): int => (int) $day->sum('order_cents')),
            $firstDate, $lastDate, $options['group'],
        );
        $statusCounts = collect(['pending', 'preparing', 'ready', 'completed', 'cancelled'])
            ->mapWithKeys(fn (string $status) => [$status => (int) $totals->where('status', $status)->sum('payment_count')])
            ->filter();
        $byMethod = $mixTotals->groupBy('payment_method');
        $parts = collect(array_keys(PaymentOption::labels()))
            ->filter(fn (string $method) => in_array($method, ['cash', 'gcash'], true) || $byMethod->has($method))
            ->mapWithKeys(fn (string $method) => [$method => (int) $byMethod->get($method, collect())->sum('payment_count')]);

        $best = OrderItem::query()->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->whereIn('order_items.order_id', (clone $paid)->select('payments.order_id'))
            ->selectRaw('menu_items.id, menu_items.name as item_name, SUM(order_items.quantity) as quantity_sold, SUM(order_items.subtotal) as revenue')
            ->groupBy('menu_items.id', 'menu_items.name')->get();
        $best = match ($options['rank']) {
            'least' => $best->sortBy([['quantity_sold', 'asc'], ['item_name', 'asc'], ['id', 'asc']]),
            'revenue' => $best->sortBy([['revenue', 'desc'], ['item_name', 'asc'], ['id', 'asc']]),
            default => $best->sortBy([['quantity_sold', 'desc'], ['item_name', 'asc'], ['id', 'asc']]),
        };
        $menuMetrics = [
            'quantity' => (int) $best->sum('quantity_sold'),
            'uniqueItems' => $best->count(),
            'revenueCents' => $best->sum(fn (OrderItem $item): int => (int) round($item->revenue * 100)),
        ];

        $columns = ['payments.id', 'payments.order_id', 'payments.payment_method', 'payments.paid_at', 'payments.status'];
        if ($actor->isAdmin()) {
            $columns = [...$columns, 'payments.amount_received', 'payments.change_amount', 'payments.recorded_by_name'];
        }
        if ($options['payment_sort'] === 'value') {
            $paid->orderByDesc('orders.total_amount');
        }
        $direction = $options['payment_sort'] === 'oldest' ? 'asc' : 'desc';
        $paid->with(['order:id,order_number,total_amount,status,user_id', 'order.cashier:id,name'])
            ->orderBy('payments.paid_at', $direction)->orderBy('payments.id', $direction);

        $pageSize = 8;
        $resetPaymentPage = $paymentPage > max(1, (int) ceil($paidCount / $pageSize));
        $payments = $paymentPage === null
            ? $paid->get($columns)
            : $paid->paginate($pageSize, $columns, 'payment_page', $resetPaymentPage ? 1 : $paymentPage, $paidCount)
                ->appends(['section' => 'payments'] + $options + ['from' => $from, 'to' => $to])
                ->fragment('recorded-payments');
        $netSales = (int) $totals->sum('order_cents') / 100 - $refundValue;
        $grossTender = $mixTotals->sum('tender_cents') / 100;
        $cashChange = $mixTotals->sum('change_cents') / 100;
        $methodTotals = $parts->map(function (int $count, string $method) use ($byMethod): array {
            $rows = $byMethod->get($method, collect());

            return [
                'count' => $count,
                'value' => $rows->sum('order_cents') / 100,
                'received' => $rows->sum('tender_cents') / 100,
                'change' => $rows->sum('change_cents') / 100,
            ];
        });

        return compact('paidCount', 'orderValue', 'trend', 'trendGaps', 'statusCounts', 'parts', 'grossTender', 'cashChange', 'methodTotals', 'best', 'menuMetrics', 'resetPaymentPage', 'payments', 'customers', 'ordersWithoutCustomerCount', 'refundCount', 'refundValue', 'netSales', 'customersServed', 'servedWithoutCount', 'orderHistory');
    }

    private function paymentTotals(Builder $paid, bool $includeTender): Collection
    {
        $paymentDay = $this->businessDateSql($paid, 'payments.paid_at');
        $totals = (clone $paid)->toBase()
            ->selectRaw("{$paymentDay} as payment_date, payments.payment_method, orders.status, COUNT(*) as payment_count, SUM(ROUND(orders.total_amount * 100)) as order_cents")
            ->groupBy('payment_date', 'payments.payment_method', 'orders.status');
        if ($includeTender) {
            $totals->selectRaw('SUM(ROUND(payments.amount_received * 100)) as tender_cents, SUM(ROUND(payments.change_amount * 100)) as change_cents');
        }

        return $totals->get();
    }

    /**
     * @param  Collection<string, int>  $dailyCents
     * @return array{
     *     points: Collection<int, array{label: string, value: float, partial: ?array{from: string, to: string}}>,
     *     gaps: array<int, array{count: int, from: string, to: string}>
     * }
     */
    private function reportTrend(Collection $dailyCents, Carbon $rangeStart, Carbon $rangeEnd, string $group): array
    {
        if ($dailyCents->isEmpty()) {
            return ['points' => collect(), 'gaps' => []];
        }

        $bucket = fn (Carbon $day): Carbon => match ($group) {
            'week' => $day->copy()->startOfWeek(),
            'month' => $day->copy()->startOfMonth(),
            default => $day,
        };
        $nextBucket = fn (Carbon $day): Carbon => match ($group) {
            'week' => $day->copy()->addWeek(),
            'month' => $day->copy()->addMonth(),
            default => $day->copy()->addDay(),
        };
        $totals = collect();
        foreach ($dailyCents as $date => $cents) {
            $key = $bucket(RestaurantBusinessDay::date($date))->toDateString();
            $totals->put($key, $totals->get($key, 0) + $cents);
        }
        $start = $bucket($rangeStart);
        $end = $bucket($rangeEnd);

        // Fill quiet periods on the chart while keeping very long custom ranges usable.
        for ($day = $start, $step = 0; $day <= $end && $step < 92; $step++, $day = $nextBucket($day)) {
            $date = $day->toDateString();
            if (! $totals->has($date)) {
                $totals->put($date, 0);
            }
        }

        $points = collect();
        $gaps = [];
        $expected = $start;
        foreach ($totals->sortKeys() as $date => $cents) {
            $day = RestaurantBusinessDay::date($date);
            if ($expected < $day) {
                $gaps[$points->count()] = $this->reportTrendGap($expected, $day, $rangeStart, $rangeEnd, $group);
            }
            $expected = $nextBucket($day);
            $periodEnd = $expected->copy()->subDay();
            $partial = $day < $rangeStart || $periodEnd > $rangeEnd
                ? ['from' => $day->max($rangeStart)->toDateString(), 'to' => $periodEnd->min($rangeEnd)->toDateString()]
                : null;

            $points->push([
                'label' => match ($group) {
                    'month' => $day->format('M Y'),
                    'week' => 'Week of '.$day->format('j M Y'),
                    default => $day->format('j M Y'),
                },
                'value' => $cents / 100,
                'partial' => $partial,
            ]);
        }
        if ($expected <= $end) {
            $gaps[$points->count()] = $this->reportTrendGap($expected, $nextBucket($end), $rangeStart, $rangeEnd, $group);
        }

        return ['points' => $points, 'gaps' => $gaps];
    }

    /** @return array{count: int, from: string, to: string} */
    private function reportTrendGap(Carbon $first, Carbon $after, Carbon $rangeStart, Carbon $rangeEnd, string $group): array
    {
        return [
            'count' => (int) match ($group) {
                'week' => $first->diffInWeeks($after),
                'month' => $first->diffInMonths($after),
                default => $first->diffInDays($after),
            },
            'from' => $first->max($rangeStart)->toDateString(),
            'to' => $after->copy()->subDay()->min($rangeEnd)->toDateString(),
        ];
    }

    public function dashboard(Carbon $day, User $user, bool $previousPeriod): array
    {
        $todayOrders = RestaurantBusinessDay::constrain(Order::visibleTo($user), 'ordered_at', $day);
        $dailyStatuses = (clone $todayOrders)->selectRaw('status, count(*) as count')->groupBy('status')->pluck('count', 'status');
        $dailyPayments = $this->recordedSales(RestaurantBusinessDay::constrain(Payment::query(), 'paid_at', $day))
            ->whereHas('order', fn (Builder $query) => $query->visibleTo($user))
            ->with('order')->get();
        $refundValue = RestaurantBusinessDay::constrain(Payment::query(), 'payments.refunded_at', $day)
            ->where('payments.status', 'refunded')->join('orders', 'orders.id', '=', 'payments.order_id')
            ->when($user->role === 'cashier', fn (Builder $query) => $query->where('orders.user_id', $user->id))
            ->sum('orders.total_amount');

        $catalog = MenuItem::query();
        $canManageMenu = $user->status === 'active' && in_array($user->role, ['admin', 'manager'], true);
        $isAdmin = $user->status === 'active' && $user->role === 'admin';
        $active = Order::visibleTo($user)->whereIn('status', Order::ACTIVE_STATUSES);
        $activeStatuses = (clone $active)->selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count', 'status');
        $queue = collect(Order::ACTIVE_STATUSES)->flatMap(
            fn (string $status) => (clone $active)->with('cashier', 'payment')->where('status', $status)->oldest('ordered_at')->limit(3)->get(),
        );
        $dashboard = [
            'day' => $day,
            'sales' => $dailyPayments->sum('order.total_amount'),
            'refundValue' => $refundValue,
            'netSales' => $dailyPayments->sum('order.total_amount') - $refundValue,
            'orders' => $dailyStatuses->sum(),
            'dailyStatuses' => $dailyStatuses,
            'pending' => $activeStatuses->sum(),
            'activeStatuses' => $activeStatuses,
            'customers' => (int) (clone $todayOrders)->where('status', '!=', 'cancelled')->sum('customer_count'),
            'ordersWithoutCustomerCount' => (clone $todayOrders)->where('status', '!=', 'cancelled')->whereNull('customer_count')->count(),
            'recent' => Order::visibleTo($user)->with('payment', 'cashier')->latest('ordered_at')->orderByDesc('id')->take(8)->get(),
            'queue' => $queue,
            'payments' => $dailyPayments,
            'menuCount' => $canManageMenu ? (clone $catalog)->count() : 0,
            'availableCount' => $canManageMenu ? $catalog->orderable()->count() : 0,
        ];

        if ($isAdmin) {
            $dashboard += $this->adminDashboard($day, $previousPeriod);
        } elseif ($canManageMenu) {
            $dashboard['completedOrders'] = $this->completedOrdersOn($day);
            $dashboard['serviceActivity'] = $todayOrders->latest('ordered_at')->orderByDesc('id')->take(3)->get();
        }

        return $dashboard;
    }

    /** Count each order on the day of its first recorded completion. */
    private function completedOrdersOn(Carbon $day): int
    {
        $start = RestaurantBusinessDay::startUtc($day);
        $end = RestaurantBusinessDay::nextStartUtc($day);
        $completionSuffix = ' changed to completed';
        $orders = Order::query();
        $orderDescription = $orders->getConnection()->getDriverName() === 'sqlite'
            ? 'orders.order_number || ?'
            : 'concat(orders.order_number, ?)';

        $completions = ActivityLog::query()->select('description')
            ->where('action', 'order.status_changed')
            ->where('description', 'like', '%'.$completionSuffix)
            ->where('created_at', '<', $end)
            ->groupBy('description')
            ->havingRaw('MIN(created_at) >= ?', [$start]);

        return $orders->where('orders.status', 'completed')
            ->joinSub($completions, 'completions', fn (JoinClause $join) => $join
                ->whereRaw("completions.description = {$orderDescription}", [$completionSuffix]))
            ->count();
    }

    private function adminDashboard(Carbon $day, bool $previousPeriod): array
    {
        $end = $day->copy()->subDays($previousPeriod ? 7 : 0);
        $start = $end->copy()->subDays(6);
        $periodPayments = $this->recordedSales(RestaurantBusinessDay::constrain(Payment::query(), 'payments.paid_at', $start, $end));
        $paymentDay = $this->businessDateSql($periodPayments, 'payments.paid_at');
        $trend = (clone $periodPayments)->join('orders', 'orders.id', '=', 'payments.order_id')
            ->selectRaw("{$paymentDay} as business_date, SUM(orders.total_amount) as sales")
            ->groupBy('business_date')->pluck('sales', 'business_date');
        $periodOrders = RestaurantBusinessDay::constrain(Order::query(), 'ordered_at', $start, $end);
        $orderDay = $this->businessDateSql($periodOrders, 'ordered_at');
        $volume = $periodOrders->selectRaw("{$orderDay} as business_date, COUNT(*) as orders")
            ->groupBy('business_date')->pluck('orders', 'business_date');
        $series = collect(range(0, 6))->map(function (int $offset) use ($start, $trend, $volume): array {
            $date = $start->copy()->addDays($offset);
            $key = $date->toDateString();

            return [
                'label' => $date->format('j M'),
                'value' => (float) ($trend[$key] ?? 0),
                'orders' => (int) ($volume[$key] ?? 0),
            ];
        });
        $bestSellers = OrderItem::query()
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->whereIn('order_id', $periodPayments->select('order_id'))
            ->selectRaw('menu_items.name, SUM(order_items.quantity) AS quantity, SUM(order_items.subtotal) AS revenue')
            ->groupBy('menu_items.id', 'menu_items.name')->orderByDesc('quantity')
            ->orderBy('menu_items.name')->orderBy('menu_items.id')->limit(4)->get();
        $activities = ActivityLog::with('user')->latest()->orderByDesc('id')->take(3)->get();
        $orderNumbers = $this->activityOrderNumbers($activities);

        return [
            'series' => $series,
            'periodStart' => $start,
            'periodEnd' => $end,
            'bestSellers' => $bestSellers,
            'staffCount' => User::count(),
            'activeStaffCount' => User::where('status', 'active')->count(),
            'activities' => $activities,
            'activityOrders' => Order::whereIn('order_number', $orderNumbers->values()->unique())
                ->pluck('id', 'order_number'),
            'activityOrderNumbers' => $orderNumbers,
        ];
    }

    private function recordedSales(Builder $payments): Builder
    {
        return $payments->where(fn (Builder $query) => $query->where('payments.status', 'paid')
            ->orWhere(fn (Builder $refunded) => $refunded->where('payments.status', 'refunded')->whereNotNull('payments.refunded_at')));
    }

    private function businessDateSql(Builder $query, string $column): string
    {
        $timestamp = $query->getQuery()->getGrammar()->wrap($column);

        // Manila is UTC+08:00 throughout this application's records. Keep conversion in grouping only.
        return $query->getConnection()->getDriverName() === 'sqlite'
            ? "DATE(SUBSTR({$timestamp}, 1, 19), '+8 hours')"
            : "DATE(DATE_ADD({$timestamp}, INTERVAL 8 HOUR))";
    }

    public function activityOrderNumbers(Collection $activities): Collection
    {
        return $activities->mapWithKeys(function (ActivityLog $event): array {
            if ($event->order_reference) {
                return [$event->id => $event->order_reference];
            }

            if (in_array($event->action, ActivityLog::ORDER_ACTIONS, true)
                && preg_match('/\bORD-\d{8}-[A-Z0-9]{5}\b/', $event->description, $match)) {
                return [$event->id => $match[0]];
            }

            return [];
        });
    }
}
