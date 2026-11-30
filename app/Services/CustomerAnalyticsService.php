<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

class CustomerAnalyticsService
{
    public const TYPES = ['dine_in' => 'Dine-in', 'takeout' => 'Takeout'];

    private const VALID_COUNT = 'orders.customer_count BETWEEN 1 AND 1000';

    public function __construct(private LifecycleReportQuery $lifecycle) {}

    public function report(User $actor, OperationalReportPeriod $period): array
    {
        abort_unless(in_array($actor->role, User::OFFICE_ROLES, true) && $actor->isActiveStaff(), 403);

        $management = $actor->role !== 'cashier';
        $priorPeriod = $period->preceding();
        $range = $management ? new OperationalReportPeriod($priorPeriod->from, $period->to) : $period;
        $orders = $this->lifecycle->forStaff($actor)
            ->join('orders', 'orders.id', '=', 'lifecycle.id')
            ->where('lifecycle.status', 'completed')
            ->where(fn (Builder $cohort) => $range->constrain($cohort, 'lifecycle.completed_at')->orWhereNull('lifecycle.completed_at'));
        $date = OperationalReportPeriod::localDate('lifecycle.completed_at');
        $validCount = self::VALID_COUNT;
        $orders->select('lifecycle.order_type')->selectRaw("{$date} AS local_day, COUNT(*) AS eligible,
            COUNT(CASE WHEN {$validCount} THEN 1 END) AS counted,
            COALESCE(SUM(CASE WHEN {$validCount} THEN orders.customer_count END), 0) AS customers")
            ->groupBy('local_day', 'lifecycle.order_type');

        if ($management) {
            $this->withManagementMetrics($orders, $period);
        }

        $rows = $orders->get();
        $dated = $rows->whereNotNull('local_day');
        $firstDay = $period->from->toDateString();
        $current = $dated->where('local_day', '>=', $firstDay);
        $volume = $this->volume($current);
        $daily = $current->groupBy('local_day')->map(fn (Collection $rows) => [(object) [
            'dine_in' => $rows->where('order_type', 'dine_in')->sum('customers'),
            'takeout' => $rows->where('order_type', 'takeout')->sum('customers'),
        ]]);

        $report = [
            'volume' => $volume,
            'trend' => $period->trend($daily, array_keys(self::TYPES)),
            'undated' => $rows->whereNull('local_day')->sum('eligible'),
        ];

        if ($management) {
            $report += $this->management($volume, $current, $this->volume($dated->where('local_day', '<', $firstDay)), $priorPeriod);
        }

        return $report;
    }

    private function withManagementMetrics(Builder $orders, OperationalReportPeriod $period): void
    {
        $hour = OperationalReportPeriod::localHour('lifecycle.completed_at');
        $validPayment = LifecycleReportQuery::successfulPaymentCondition('payments');
        $validCount = self::VALID_COUNT;
        $matches = "{$validCount} AND {$validPayment} AND payments.paid_at BETWEEN lifecycle.ordered_at AND lifecycle.completed_at"
            .' AND (payments.refunded_at IS NULL OR payments.refunded_at >= lifecycle.completed_at)';

        $orders->leftJoin('payments', 'payments.order_id', '=', 'lifecycle.id')
            ->selectRaw("{$hour} AS local_hour,
                SUM(CASE WHEN orders.customer_count = 1 THEN 1 ELSE 0 END) AS one,
                SUM(CASE WHEN orders.customer_count = 2 THEN 1 ELSE 0 END) AS two,
                SUM(CASE WHEN orders.customer_count BETWEEN 3 AND 4 THEN 1 ELSE 0 END) AS three_four,
                SUM(CASE WHEN orders.customer_count BETWEEN 5 AND 1000 THEN 1 ELSE 0 END) AS five_plus,
                COUNT(CASE WHEN {$matches} THEN 1 END) AS matched,
                COALESCE(SUM(CASE WHEN {$matches} THEN orders.customer_count END), 0) AS matched_customers,
                COALESCE(SUM(CASE WHEN {$matches} AND (payments.refunded_at IS NULL OR payments.refunded_at >= ?)
                    THEN ROUND(orders.total_amount * 100) END), 0) AS cents",
                [RestaurantBusinessDay::nextStartUtc($period->to)])
            ->groupBy('local_hour');
    }

    private function management(Collection $volume, Collection $current, Collection $prior, OperationalReportPeriod $priorPeriod): array
    {
        $byType = $current->groupBy('order_type');
        $handoffs = $byType->map(fn (Collection $rows) => $rows->where('counted', '>', 0)->groupBy('local_hour')->sortKeys()
            ->map(fn (Collection $hour, int $key): object => (object) ['local_hour' => $key, 'customers' => $hour->sum('customers')]));
        $dineIn = $byType->get('dine_in', collect());
        $sizes = (object) collect(['one', 'two', 'three_four', 'five_plus'])->mapWithKeys(fn (string $bucket) => [$bucket => $dineIn->sum($bucket)])->all();
        $spend = $byType->map(fn (Collection $rows): object => (object) [
            'matched' => $rows->sum('matched'), 'customers' => $rows->sum('matched_customers'), 'cents' => $rows->sum('cents'),
        ]);

        $comparison = collect(array_keys(self::TYPES))->mapWithKeys(function (string $type) use ($volume, $prior): array {
            $before = $prior[$type]->customers ?? 0;
            $after = $volume[$type]->customers ?? 0;

            return [$type => ['prior' => $before, 'current' => $after, 'difference' => $after - $before,
                'percent' => $before > 0 ? ($after - $before) / $before * 100 : null]];
        });

        return compact('handoffs', 'sizes', 'prior', 'priorPeriod', 'comparison', 'spend');
    }

    private function volume(Collection $rows): Collection
    {
        return $rows->groupBy('order_type')->map(fn (Collection $orders): object => (object) [
            'eligible' => $orders->sum('eligible'), 'counted' => $orders->sum('counted'), 'customers' => $orders->sum('customers'),
        ]);
    }
}
