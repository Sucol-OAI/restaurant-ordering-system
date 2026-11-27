<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TableStatusService
{
    public function __construct(private ActivityLogService $logs, private WorkspaceRevisionService $revisions) {}

    public function change(RestaurantTable $table, User $actor, string $expected, int $revision, string $target): void
    {
        DB::transaction(function () use ($table, $actor, $expected, $revision, $target): void {
            $current = RestaurantTable::query()->lockForUpdate()->findOrFail($table->id);
            $this->assertCurrent($current, $expected, $revision, 'table');

            $allowed = match ($current->status) {
                RestaurantTable::AVAILABLE => [RestaurantTable::OCCUPIED, RestaurantTable::INACTIVE],
                RestaurantTable::OCCUPIED, RestaurantTable::INACTIVE => [RestaurantTable::AVAILABLE],
                default => [],
            };

            if (! in_array($target, $allowed, true)) {
                throw ValidationException::withMessages(['table' => 'This table cannot move to the requested status.']);
            }

            if ($current->activeOrders()->exists()) {
                throw ValidationException::withMessages(['table' => 'This table has an active order. Finish it before changing the table status.']);
            }

            $this->setStatus($current, $actor, $target);
        }, attempts: 3);
    }

    public function assertCurrent(RestaurantTable $table, string $expected, int $revision, string $errorField): void
    {
        $prefix = $this->descriptionPrefix($table);
        $currentRevision = ActivityLog::query()->where('action', ActivityLog::TABLE_STATUS_ACTION)
            ->where('description', 'like', $prefix.'%')->latest('id')->value('id');

        if ($table->status !== $expected || $revision !== (int) $currentRevision) {
            throw ValidationException::withMessages([$errorField => 'This table’s status changed. Review its current status and try again.']);
        }
    }

    /** Set and log the status inside the caller's transaction while it holds the table lock. */
    public function setStatus(RestaurantTable $table, User $actor, string $target): void
    {
        $previous = $table->status;

        if ($previous === $target) {
            return;
        }

        $table->update(['status' => $target]);
        $description = $this->descriptionPrefix($table).$table->label.' changed from '.ucfirst($previous).' to '.ucfirst($target).'.';
        $this->logs->record($actor, ActivityLog::TABLE_STATUS_ACTION, $description);
        $this->revisions->advance('tables');
    }

    /** @return array{candidates: list<string>, conflicts: list<string>} */
    public function reconcile(?User $actor): array
    {
        return DB::transaction(function () use ($actor): array {
            $query = RestaurantTable::query()->orderBy('id');
            $tables = $actor ? $query->lockForUpdate()->get() : $query->get();
            $tables->loadCount('activeOrders');
            $conflicts = [];
            $candidates = [];

            foreach ($tables as $table) {
                if (! in_array($table->status, RestaurantTable::STATUSES, true)
                    || $table->active_orders_count > 1
                    || ($table->status === RestaurantTable::INACTIVE && $table->active_orders_count > 0)) {
                    $conflicts[] = "#{$table->id} {$table->label} ({$table->status}, {$table->active_orders_count} active orders)";
                } elseif ($table->status === RestaurantTable::AVAILABLE && $table->active_orders_count === 1) {
                    $candidates[] = $table;
                }
            }

            if ($actor && $conflicts === []) {
                foreach ($candidates as $table) {
                    $this->setStatus($table, $actor, RestaurantTable::OCCUPIED);
                }
            }

            return [
                'candidates' => array_map(fn (RestaurantTable $table): string => "#{$table->id} {$table->label}", $candidates),
                'conflicts' => $conflicts,
            ];
        }, attempts: 3);
    }

    private function descriptionPrefix(RestaurantTable $table): string
    {
        return ActivityLog::TABLE_STATUS_PREFIX.$table->id.ActivityLog::TABLE_STATUS_SEPARATOR;
    }
}
