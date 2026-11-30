<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class KitchenReportService
{
    public function __construct(private LifecycleReportQuery $lifecycle) {}

    public function summary(User $actor, OperationalReportPeriod $period, bool $includeItems = true): array
    {
        $prepared = $this->prepared($actor, $period);
        if (! $includeItems) {
            return ['orders' => $prepared->count()];
        }

        $quantity = $this->itemQuantity();
        $totals = $prepared->selectRaw('COUNT(*) AS orders, COALESCE(SUM(('.$quantity->toSql().')), 0) AS items', $quantity->getBindings())->first();

        return ['orders' => (int) $totals->orders, 'items' => (int) $totals->items];
    }

    private function prepared(User $actor, OperationalReportPeriod $period): Builder
    {
        abort_unless(in_array($actor->role, User::PREPARATION_ROLES, true), 403);

        return $period->constrain($this->lifecycle->forStaff($actor, $period), 'lifecycle.ready_at');
    }

    private function itemQuantity(): Builder
    {
        return DB::table('order_items')->selectRaw('COALESCE(SUM(quantity), 0)')
            ->whereColumn('order_items.order_id', 'lifecycle.id')->where('quantity', '>', 0);
    }
}
