<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountDeletionRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const DEACTIVATED = 'deactivated';

    public const INDEPENDENT_DEACTIVATION = 'independent-deactivation';

    protected $attributes = ['status' => self::PENDING];

    protected $fillable = [
        'requester_id', 'requester_name', 'requester_role', 'reason', 'status', 'outcome',
        'resolver_id', 'resolver_name', 'resolver_role', 'explanation', 'resolved_at',
        'email_recipient', 'email_recipient_verified', 'email_state', 'email_attempts',
        'email_queued_at', 'email_attempted_at', 'email_failure',
    ];

    protected $hidden = ['email_recipient', 'email_recipient_verified', 'pending_requester_id'];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'email_queued_at' => 'datetime',
            'email_attempted_at' => 'datetime',
            'email_recipient_verified' => 'boolean',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function scopeReviewableBy(Builder $query, User $reviewer): Builder
    {
        return $query->where('requester_id', '!=', $reviewer->id);
    }

    public function scopeActionableBy(Builder $query, User $reviewer): Builder
    {
        return $query->reviewableBy($reviewer)->where('status', self::PENDING)
            ->whereRelation('requester', 'status', 'active');
    }

    public function reference(): string
    {
        return 'ADR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function outcomeMessage(): string
    {
        return match ($this->outcome ?? $this->status) {
            self::DEACTIVATED => 'Approval deactivated the account and revoked staff access. The account record and historical work were preserved.',
            self::INDEPENDENT_DEACTIVATION => 'Staff Accounts independently deactivated the account while this request was pending.',
            self::WITHDRAWN => 'This request was withdrawn. Withdrawal did not change account access.',
            self::REJECTED => 'Rejection did not change account access.',
            default => 'The account remains active while an Admin reviews the request.',
        };
    }
}
