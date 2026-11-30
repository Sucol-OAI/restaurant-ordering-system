<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LifecycleReportQuery
{
    /**
     * Normalize one row per order before a report applies any milestone date filter.
     */
    public function forStaff(User $actor, ?OperationalReportPeriod $readyWindow = null): Builder
    {
        abort_unless($actor->isActiveStaff(), 403);

        $orders = Order::visibleTo($actor)->toBase()
            ->select('id', 'order_number', 'order_type', 'ordered_at', 'status', 'table_label');

        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $separator = " INSTR(e.description, ' changed to ')";
        $reference = "SUBSTR(e.description, 1, {$separator} - 1)";
        $result = "SUBSTR(e.description, {$separator} + 12)";
        $legacyDescription = $sqlite
            ? "o.order_number || ' changed to ' || {$result}"
            : "CONCAT(o.order_number, ' changed to ', {$result})";

        if ($readyWindow !== null) {
            $events = $readyWindow->constrain(DB::table('activity_logs as e'), 'e.created_at')
                ->where('e.action', 'order.status_changed')
                ->where(fn (Builder $status) => $status->where('e.resulting_status', 'ready')->orWhereNull('e.resulting_status'));
            $linked = (clone $events)->select('e.order_id')->whereNotNull('e.order_id');
            $legacy = $events->join('orders as o', fn ($join) => $join->on('o.order_number', '=', DB::raw($reference)))
                ->whereNull('e.order_id')->select('o.id');

            // Narrow to plausible candidates, then read their full history before selecting the first Ready event.
            $orders->distinct()->where(fn (Builder $scope) => $scope->whereIn('orders.id', $linked)->orWhereIn('orders.id', $legacy));
        }

        $cancelled = $this->milestone('cancelled');
        $preparing = $this->milestone('preparing', before: 'cancelled');
        $ready = $this->milestone('ready', after: ['preparing'], before: 'cancelled');
        $completed = $this->milestone('completed', after: ['ready', 'preparing'], before: 'cancelled');

        $sql = <<<SQL
            WITH scoped_orders AS ({$orders->toSql()}),
            event_candidates AS (
                SELECT e.id, o.id AS order_id, e.created_at, e.previous_status, e.resulting_status AS milestone
                FROM activity_logs e
                JOIN scoped_orders o ON o.id = e.order_id
                WHERE e.action = 'order.status_changed' AND e.resulting_status IS NOT NULL
                    AND e.created_at >= o.ordered_at
                    AND (e.order_reference IS NULL OR HEX(e.order_reference) = HEX(o.order_number))
                UNION ALL
                SELECT e.id, o.id AS order_id, e.created_at, e.previous_status, {$result} AS milestone
                FROM activity_logs e
                JOIN scoped_orders o ON o.order_number = {$reference}
                WHERE e.action = 'order.status_changed'
                    AND (e.order_id IS NULL OR e.resulting_status IS NULL)
                    AND (e.order_id IS NULL OR e.order_id = o.id)
                    AND (e.order_reference IS NULL OR HEX(e.order_reference) = HEX(o.order_number))
                    AND (e.resulting_status IS NULL OR HEX(e.resulting_status) = HEX({$result}))
                    AND HEX(e.description) = HEX({$legacyDescription})
                    AND e.created_at >= o.ordered_at
            ),
            milestones AS (
                SELECT * FROM event_candidates
                WHERE (HEX(milestone) = HEX('preparing') AND (previous_status IS NULL OR previous_status = 'pending'))
                    OR (HEX(milestone) = HEX('ready') AND (previous_status IS NULL OR previous_status = 'preparing'))
                    OR (HEX(milestone) = HEX('completed') AND (previous_status IS NULL OR previous_status = 'ready'))
                    OR (HEX(milestone) = HEX('cancelled') AND (previous_status IS NULL OR previous_status IN ('pending', 'preparing', 'ready', 'completed')))
            ),
            cancelled AS ({$cancelled}),
            preparing AS ({$preparing}),
            ready AS ({$ready}),
            completed AS ({$completed})
            SELECT o.*, preparing.created_at AS preparing_at, ready.created_at AS ready_at,
                completed.created_at AS completed_at, cancelled.created_at AS cancelled_at
            FROM scoped_orders o
            LEFT JOIN preparing ON preparing.order_id = o.id AND preparing.sequence_number = 1
            LEFT JOIN ready ON ready.order_id = o.id AND ready.sequence_number = 1
            LEFT JOIN completed ON completed.order_id = o.id AND completed.sequence_number = 1
            LEFT JOIN cancelled ON cancelled.order_id = o.id AND cancelled.sequence_number = 1
            SQL;

        return DB::query()->fromRaw("({$sql}) AS lifecycle", $orders->getBindings());
    }

    private function milestone(string $status, array $after = [], ?string $before = null): string
    {
        $joins = '';
        $condition = '';
        if ($before !== null) {
            $joins .= " LEFT JOIN {$before} upper_event ON upper_event.order_id = e.order_id AND upper_event.sequence_number = 1";
            $condition .= ' AND (upper_event.id IS NULL OR (e.created_at, e.id) < (upper_event.created_at, upper_event.id))';
        }
        foreach ($after as $milestone) {
            $joins .= " LEFT JOIN {$milestone} ON {$milestone}.order_id = e.order_id AND {$milestone}.sequence_number = 1";
            $condition .= " AND ({$milestone}.id IS NULL OR (e.created_at, e.id) > ({$milestone}.created_at, {$milestone}.id))";
        }

        return 'SELECT e.*, ROW_NUMBER() OVER (PARTITION BY e.order_id ORDER BY e.created_at, e.id) AS sequence_number'
            ." FROM milestones e{$joins} WHERE e.milestone = '{$status}'{$condition}";
    }

    public static function successfulPaymentCondition(string $payment): string
    {
        return "(({$payment}.status = 'paid' AND {$payment}.refunded_at IS NULL)"
            ." OR ({$payment}.status = 'refunded' AND {$payment}.refunded_at >= {$payment}.paid_at))";
    }
}
