<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StaffManagementService
{
    public function __construct(
        private StaffAccountAccess $access,
        private AccountDeletionService $deletions,
        private ActivityLogService $activity,
        private ImageUploadService $images,
    ) {}

    /** @param Closure(User): array{name: string, email: string, password: string, role?: string} $validate */
    public function create(User $requester, Closure $validate): void
    {
        $this->access->transaction(function () use ($requester, $validate): void {
            $actor = $this->access->activeActor($requester->id);
            abort_unless(in_array($actor->role, ['admin', 'manager'], true), 403);
            $data = $validate($actor);
            $account = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => $actor->isAdmin() ? $data['role'] : 'cashier',
            ]);
            if ($account->isAdmin()) {
                $this->deletions->reviewerChanged($account);
            }
        });
    }

    /** @param Closure(User, User): array{name: string, email?: string, role?: string} $validate */
    public function update(User $requester, User $target, Closure $validate): ?string
    {
        return $this->access->transaction(function () use ($requester, $target, $validate): ?string {
            [$actor, $account] = $this->lockManagedAccount($requester, $target);
            $data = $validate($actor, $account);
            $attributes = array_intersect_key($data, array_flip($actor->isAdmin() ? ['name', 'email', 'role'] : ['name']));
            $oldRole = $account->role;
            $oldRoleLabel = $account->roleLabel();
            $roleChanged = isset($attributes['role']) && $oldRole !== $attributes['role'];
            if ($roleChanged && $this->access->protectsLastAdmin($account)) {
                return 'The last active Admin must retain access.';
            }
            if ($roleChanged && $account->is($actor)) {
                return 'You cannot change your own role.';
            }

            if (isset($attributes['email']) && $account->email !== $attributes['email']) {
                $account->email_verified_at = null;
            }
            if ($roleChanged) {
                $account->notifications()->reorder()->whereNull('audience_role')->update(['audience_role' => $oldRole]);
            }
            if ($roleChanged) {
                $account->setRememberToken(Str::random(60));
            }
            $account->fill($attributes)->save();
            if ($roleChanged) {
                $this->access->revokeSessions($account);
                $this->activity->recordAccountAction($actor, $account, 'staff.role_changed',
                    change: $oldRoleLabel.' → '.$account->roleLabel());
                $this->deletions->reviewerChanged($account);
            }

            return null;
        });
    }

    /** @param Closure(): string $validateExpectedStatus */
    public function toggleStatus(User $requester, User $target, Closure $validateExpectedStatus): string
    {
        return $this->access->transaction(function () use ($requester, $target, $validateExpectedStatus): string {
            [$actor, $account] = $this->lockManagedAccount($requester, $target);
            abort_if($this->access->protectsLastAdmin($account), 422, 'The last active Admin must retain access.');
            abort_if($account->is($actor), 422, 'You cannot deactivate your own account.');
            $expected = $validateExpectedStatus();
            abort_if($account->status !== $expected, 409, 'Account access changed. Refresh Staff Accounts and review the current status.');

            $status = $expected === 'active' ? 'inactive' : 'active';
            $this->access->setStatus($account, $status);
            if ($status === 'inactive') {
                $this->deletions->independentlyDeactivated($actor, $account);
            } else {
                $this->activity->recordAccountAction($actor, $account, 'staff.activated', change: 'Inactive → Active');
                $this->deletions->reviewerChanged($account);
            }

            return $status;
        });
    }

    public function delete(User $requester, User $target): ?string
    {
        return $this->access->transaction(function () use ($requester, $target): ?string {
            $actor = $this->access->activeActor($requester->id);
            abort_unless($actor->isAdmin(), 403);
            $account = User::lockForUpdate()->findOrFail($target->id);
            if ($this->access->protectsLastAdmin($account)) {
                return 'The last active Admin must retain access.';
            }
            if ($account->is($actor)) {
                return 'Use My Profile to request account deletion.';
            }
            if ($this->access->hasRemovalHistory($account)) {
                return 'Staff accounts linked to saved orders, activity or deletion request history cannot be deleted.';
            }

            $this->access->setStatus($account, 'inactive');
            $photo = $account->profile_image_path;
            $account->notifications()->delete();
            $account->delete();
            if ($account->isAdmin()) {
                $this->deletions->reviewerChanged($account);
            }
            $this->activity->recordAccountAction($actor, $account, 'staff.removed', outcome: 'removed');
            DB::afterCommit(fn () => $this->images->delete($photo, 'profile-images'));

            return null;
        });
    }

    /** @return array{User, User} */
    private function lockManagedAccount(User $requester, User $target): array
    {
        $actor = $this->access->activeActor($requester->id);
        $account = User::lockForUpdate()->findOrFail($target->id);
        abort_unless($actor->isAdmin() || ($actor->role === 'manager' && $account->role === 'cashier'), 403);

        return [$actor, $account];
    }
}
