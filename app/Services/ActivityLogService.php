<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\User;

class ActivityLogService
{
    public function record(?User $user, string $action, string $description = ''): void
    {
        ActivityLog::create(['user_id' => $user?->id, 'action' => $action, 'description' => $description]);
    }

    public function recordAccountAction(User $actor, User $target, string $action, ?AccountDeletionRequest $request = null, ?string $previous = null, ?string $outcome = null, ?string $change = null): void
    {
        $reference = $request ? ' · '.$request->reference() : '';
        $details = $change === null ? '' : ' · '.$change;
        ActivityLog::create([
            'user_id' => $actor->id,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => $actor->role,
            'action' => $action,
            'description' => (ActivityLog::ACTION_DETAILS[$action][0] ?? $action).' · Staff #'.$target->id.$reference.$details,
            'account_deletion_request_id' => $request?->id,
            'target_user_id' => $target->id,
            'previous_status' => $previous,
            'resulting_status' => $request?->status,
            'account_outcome' => $outcome ?? $request?->outcome,
        ]);
    }

    public function recordOrder(User $user, Order $order, string $event, string $description, ?string $previousStatus, ?User $authorizer = null, array $details = [], ?int $initiatorId = null, ?string $initiatorName = null): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'order_reference' => $order->order_number,
            'authorizer_id' => $authorizer?->id,
            'authorizer_name' => $authorizer?->name,
            'initiator_id' => $initiatorId ?? $user->id,
            'initiator_name' => $initiatorName ?? $user->name,
            'action_details' => $details === [] ? null : $details,
            'actor_id' => $user->id,
            'actor_name' => $user->name,
            'actor_role' => $user->role,
            'previous_status' => $previousStatus,
            'resulting_status' => $order->status,
            'action' => $event,
            'description' => $description,
        ]);
    }
}
