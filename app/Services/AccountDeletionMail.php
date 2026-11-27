<?php

namespace App\Services;

use App\Jobs\DeliverAccountDeletionDecision;
use App\Mail\AccountDeletionDecision;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Throwable;

class AccountDeletionMail
{
    public function prepare(AccountDeletionRequest $request, User $recipient): void
    {
        $address = filter_var($recipient->email, FILTER_VALIDATE_EMAIL);
        $verified = $recipient->email_verified_at !== null;
        $eligible = $address && ($verified || config('mail.default') === 'log');
        $request->update([
            'email_recipient' => $address ?: null,
            'email_recipient_verified' => $verified,
            'email_state' => $eligible ? 'pending' : 'unavailable',
            'email_failure' => $eligible ? null : 'A usable decision email address is unavailable.',
        ]);

        if ($eligible) {
            DB::afterCommit(fn () => $this->schedule($request->id));
        }
    }

    public function schedule(int $id): bool
    {
        try {
            return DB::transaction(function () use ($id): bool {
                $request = AccountDeletionRequest::query()->lockForUpdate()->findOrFail($id);
                if ($request->status !== AccountDeletionRequest::APPROVED || ! $this->canRetry($request)) {
                    return false;
                }

                $request->update(['email_state' => 'queued', 'email_queued_at' => now(), 'email_failure' => null]);
                Queue::connection('database')->push(new DeliverAccountDeletionDecision($id));

                return true;
            }, attempts: 3);
        } catch (Throwable) {
            try {
                AccountDeletionRequest::query()->whereKey($id)->whereIn('email_state', ['pending', 'failed', 'queued'])
                    ->update(['email_failure' => 'Queue dispatch failed. Retry from Staff Accounts.']);
            } catch (Throwable) {
                Log::warning('Could not update decision email dispatch feedback.', ['request_id' => $id]);
            }

            return false;
        }
    }

    public function canRetry(AccountDeletionRequest $request): bool
    {
        return in_array($request->email_state, ['pending', 'failed'], true)
            || ($request->email_state === 'queued' && $request->email_queued_at?->lt(now()->subMinutes(10)));
    }

    public function deliver(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $request = AccountDeletionRequest::query()->lockForUpdate()->findOrFail($id);
            if ($request->status !== AccountDeletionRequest::APPROVED || $request->email_state !== 'queued') {
                return;
            }

            $mailer = config('mail.default');
            $localLog = $mailer === 'log';
            if (! filter_var($request->email_recipient, FILTER_VALIDATE_EMAIL) ||
                (! $localLog && ! $request->email_recipient_verified)) {
                $request->update(['email_state' => 'unavailable', 'email_failure' => 'A verified email address is unavailable.']);

                return;
            }

            $request->email_attempts++;
            $request->email_attempted_at = now();
            try {
                $sent = Mail::mailer($mailer)->to($request->email_recipient)->send(new AccountDeletionDecision($request->reference()));
            } catch (Throwable) {
                $sent = null;
            }

            $request->email_state = $sent ? ($localLog ? 'logged' : 'transport-accepted') : 'failed';
            $request->email_failure = $sent ? null : 'The mailer did not accept the message. Retry from Staff Accounts.';
            $request->save();
        });
    }
}
