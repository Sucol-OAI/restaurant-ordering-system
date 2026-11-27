<?php

namespace App\Jobs;

use App\Services\AccountDeletionMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverAccountDeletionDecision implements ShouldQueue
{
    use Queueable;

    public $timeout = 30;

    public $tries = 3;

    public function __construct(public int $requestId) {}

    public function handle(AccountDeletionMail $mail): void
    {
        $mail->deliver($this->requestId);
    }
}
