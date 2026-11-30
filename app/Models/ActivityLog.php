<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    public const TABLE_STATUS_ACTION = 'table.status_changed';

    public const TABLE_STATUS_PREFIX = 'Table #';

    public const TABLE_STATUS_SEPARATOR = ' · ';

    public const ORDER_ACTIONS = ['order.created', 'order.status_changed', 'payment.completed', 'order.action_requested', 'order.action_rejected', 'order.voided', 'order.edited', 'payment.refunded', 'cash.discrepancy_recorded'];

    public const SERVICE_ACTIONS = [...self::ORDER_ACTIONS, self::TABLE_STATUS_ACTION];

    public const ACTION_DETAILS = [
        'order.created' => ['Order created', 'Orders'],
        'order.status_changed' => ['Order status changed', 'Orders'],
        'order.action_requested' => ['Order action requested', 'Orders'],
        'order.action_rejected' => ['Order action rejected', 'Orders'],
        'order.voided' => ['Order voided', 'Orders'],
        'order.edited' => ['Order details edited', 'Orders'],
        'payment.refunded' => ['Payment refunded', 'Payments'],
        'cash.discrepancy_recorded' => ['Cash discrepancy recorded', 'Payments'],
        'payment.completed' => ['Payment recorded', 'Payments'],
        self::TABLE_STATUS_ACTION => ['Table status changed', 'Tables'],
        'account_deletion.submitted' => ['Account deletion requested', 'Staff Accounts'],
        'account_deletion.withdrawn' => ['Account deletion request withdrawn', 'Staff Accounts'],
        'account_deletion.approved' => ['Account deletion request approved', 'Staff Accounts'],
        'account_deletion.rejected' => ['Account deletion request rejected', 'Staff Accounts'],
        'staff.role_changed' => ['Staff role changed', 'Staff Accounts'],
        'staff.activated' => ['Staff account activated', 'Staff Accounts'],
        'staff.deactivated' => ['Staff account deactivated', 'Staff Accounts'],
        'staff.removed' => ['Staff account removed', 'Staff Accounts'],
    ];

    protected $fillable = [
        'user_id', 'action', 'description', 'order_id', 'actor_id', 'actor_name',
        'authorizer_id', 'authorizer_name', 'initiator_id', 'initiator_name', 'order_reference', 'action_details',
        'actor_role', 'previous_status', 'resulting_status',
        'account_deletion_request_id', 'target_user_id', 'account_outcome',
    ];

    protected $casts = ['action_details' => 'array'];

    public static function actionForLabel(string $search): ?string
    {
        $search = Str::lower(trim($search));
        foreach (self::ACTION_DETAILS as $action => [$label]) {
            if ($search === Str::lower($label)) {
                return $action;
            }
        }

        return $search === 'payment completed' ? 'payment.completed' : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
