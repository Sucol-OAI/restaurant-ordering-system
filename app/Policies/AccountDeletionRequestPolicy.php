<?php

namespace App\Policies;

use App\Models\AccountDeletionRequest;
use App\Models\User;

class AccountDeletionRequestPolicy
{
    public function viewOwn(User $actor, AccountDeletionRequest $request): bool
    {
        return $actor->isActiveStaff() && $actor->id === $request->requester_id;
    }

    public function reviewAny(User $actor): bool
    {
        return $actor->isActiveStaff() && $actor->isAdmin();
    }

    public function review(User $actor, AccountDeletionRequest $request): bool
    {
        return $this->reviewAny($actor) && $actor->id !== $request->requester_id;
    }
}
