<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffAccountAccess
{
    public const REVISION = 'account_deletion';

    public function transaction(Closure $operation): mixed
    {
        return DB::transaction(function () use ($operation): mixed {
            DB::table('workspace_revisions')->where('resource', self::REVISION)->lockForUpdate()->firstOrFail();

            return $operation();
        }, attempts: 3);
    }

    public function activeActor(int $id): User
    {
        $actor = User::query()->lockForUpdate()->findOrFail($id);
        abort_unless($actor->isActiveStaff(), 403);

        return $actor;
    }

    public function anotherActiveAdmin(User $account): bool
    {
        return User::query()->where('status', 'active')->where('role', 'admin')->whereKeyNot($account->id)->exists();
    }

    public function protectsLastAdmin(User $account): bool
    {
        return $account->isActiveStaff() && $account->isAdmin() && ! $this->anotherActiveAdmin($account);
    }

    public function setStatus(User $account, string $status): void
    {
        abort_if($status === 'inactive' && $this->protectsLastAdmin($account), 422, 'The last active Admin must retain access.');
        $account->status = $status;
        $account->setRememberToken(Str::random(60));
        $account->save();

        $this->revokeSessions($account);
    }

    public function revokeSessions(User $account): void
    {
        if (config('session.driver') === 'database') {
            $sessions = DB::connection(config('session.connection'));
            $revoke = fn () => $sessions->table(config('session.table'))->where('user_id', $account->id)->delete();

            if ($sessions === $account->getConnection()) {
                $revoke();
            } else {
                $account->getConnection()->afterCommit($revoke);
            }
        }
    }

    public function hasRemovalHistory(User $account): bool
    {
        return $account->orders()->exists() || $account->activityLogs()->exists()
            || ActivityLog::query()->where('actor_id', $account->id)->exists()
            || AccountDeletionRequest::query()->where('requester_id', $account->id)->orWhere('resolver_id', $account->id)->exists();
    }
}
