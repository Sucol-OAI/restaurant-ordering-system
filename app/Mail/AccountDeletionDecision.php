<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountDeletionDecision extends Mailable
{
    public function __construct(public string $reference) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Account deletion request approved');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.account-deletion-decision');
    }
}
