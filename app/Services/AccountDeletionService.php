<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountDeletionService
{
    public function __construct(
        private StaffAccountAccess $access,
        private ActivityLogService $activity,
        private WorkspaceRevisionService $revisions,
        private AccountDeletionMail $mail,
    ) {}

    public function submit(User $actor, string $password, ?string $reason): AccountDeletionRequest
    {
        return $this->access->transaction(function () use ($actor, $password, $reason): AccountDeletionRequest {
            $actor = $this->access->activeActor($actor->id);
            if (! Hash::check($password, $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'The password is incorrect.'])->errorBag('deletionRequest');
            }
            if ($this->access->protectsLastAdmin($actor)) {
                throw ValidationException::withMessages(['request' => 'Another active Admin is required before you can submit a request.'])->errorBag('deletionRequest');
            }
            if (AccountDeletionRequest::query()->where('pending_requester_id', $actor->id)->exists()) {
                throw ValidationException::withMessages(['request' => 'You already have a request pending review.'])->errorBag('deletionRequest');
            }

            $record = AccountDeletionRequest::create([
                'requester_id' => $actor->id,
                'requester_name' => $actor->name,
                'requester_role' => $actor->role,
                'reason' => $reason,
            ]);
            $this->activity->recordAccountAction($actor, $actor, 'account_deletion.submitted', $record);
            $this->notifyReviewers($record, 'submitted');
            $this->advance();

            return $record;
        });
    }

    /** @return array{AccountDeletionRequest, bool} */
    public function resolve(User $actor, AccountDeletionRequest $request, string $status, ?string $explanation = null): array
    {
        abort_unless(in_array($status, [AccountDeletionRequest::APPROVED, AccountDeletionRequest::REJECTED, AccountDeletionRequest::WITHDRAWN], true), 422);

        return $this->access->transaction(function () use ($actor, $request, $status, $explanation): array {
            $actor = $this->access->activeActor($actor->id);
            $request = AccountDeletionRequest::query()->lockForUpdate()->findOrFail($request->id);
            $withdrawing = $status === AccountDeletionRequest::WITHDRAWN;
            Gate::forUser($actor)->authorize($withdrawing ? 'viewOwn' : 'review', $request);
            if ($request->status !== AccountDeletionRequest::PENDING) {
                return [$request, false];
            }
            $target = User::query()->lockForUpdate()->findOrFail($request->requester_id);
            abort_unless($target->isActiveStaff(), 409, 'This account is no longer active.');
            if ($status === AccountDeletionRequest::REJECTED && blank($explanation)) {
                throw ValidationException::withMessages(['explanation' => 'Enter a decision explanation.']);
            }
            $approved = $status === AccountDeletionRequest::APPROVED;
            $this->saveResolution($request, $actor, $target, $status, $explanation, $approved ? AccountDeletionRequest::DEACTIVATED : null);

            if ($approved) {
                $this->access->setStatus($target, 'inactive');
                $this->activity->recordAccountAction($actor, $target, 'staff.deactivated', $request, AccountDeletionRequest::PENDING);
                $this->mail->prepare($request, $target);
            } elseif ($withdrawing) {
                $this->notifyReviewers($request, 'withdrawn');
            } else {
                $this->notify($request, 'rejected', $target);
            }
            $this->advance();

            return [$request, true];
        });
    }

    /** Called inside the continuity transaction for the Staff Accounts action. */
    public function independentlyDeactivated(User $actor, User $target): void
    {
        $pending = AccountDeletionRequest::query()->where('pending_requester_id', $target->id)->lockForUpdate()->first();
        if ($pending) {
            $this->saveResolution($pending, $actor, $target, AccountDeletionRequest::REJECTED,
                'Staff Accounts deactivated this account while the request was pending.', AccountDeletionRequest::INDEPENDENT_DEACTIVATION);
        }
        $this->activity->recordAccountAction($actor, $target, 'staff.deactivated', $pending,
            $pending ? AccountDeletionRequest::PENDING : null, AccountDeletionRequest::INDEPENDENT_DEACTIVATION,
            change: $pending ? null : 'Active → Inactive');
        $this->advance();
    }

    public function reviewerChanged(User $account): void
    {
        if ($account->isActiveStaff() && $account->isAdmin()) {
            foreach (AccountDeletionRequest::query()->actionableBy($account)->lazyById() as $request) {
                $this->notify($request, 'submitted', $account);
            }
        }
        $this->advance();
    }

    private function saveResolution(AccountDeletionRequest $request, User $actor, User $target, string $status, ?string $explanation, ?string $outcome): void
    {
        $request->update([
            'status' => $status,
            'resolver_id' => $actor->id,
            'resolver_name' => $actor->name,
            'resolver_role' => $actor->role,
            'resolved_at' => now(),
            'explanation' => $explanation,
            'outcome' => $outcome,
        ]);
        $this->activity->recordAccountAction($actor, $target, 'account_deletion.'.$status, $request, AccountDeletionRequest::PENDING);
    }

    private function notifyReviewers(AccountDeletionRequest $request, string $event): void
    {
        User::query()->where('role', 'admin')->where('status', 'active')->whereKeyNot($request->requester_id)
            ->eachById(fn (User $reviewer) => $this->notify($request, $event, $reviewer));
    }

    private function notify(AccountDeletionRequest $request, string $event, User $recipient): void
    {
        $key = 'account-deletion:'.$request->id.':'.$event;
        DB::table('notifications')->upsert([[
            'id' => (string) Str::uuid(),
            'type' => 'account-deletion',
            'notifiable_type' => $recipient->getMorphClass(),
            'notifiable_id' => $recipient->id,
            'event_key' => $key,
            'audience_role' => $recipient->role,
            'created_at' => now(),
            'updated_at' => now(),
            'data' => json_encode([
                'kind' => 'account-deletion-'.$event,
                'request_id' => $request->id,
                'requester_name' => $request->requester_name,
                'requester_role' => $request->requester_role,
            ], JSON_THROW_ON_ERROR),
        ]], ['notifiable_id', 'notifiable_type', 'event_key'], ['event_key']);
    }

    private function advance(): void
    {
        $this->revisions->advance(StaffAccountAccess::REVISION);
    }
}
