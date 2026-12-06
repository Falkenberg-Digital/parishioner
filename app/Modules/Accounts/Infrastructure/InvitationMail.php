<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

/** The invitation mail (ADR-0037 item 2): plain text, in the invitation's language. */
final class InvitationMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $host,
        #[SensitiveParameter] public readonly string $link,
        public readonly int $days,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.invitation.subject', ['host' => $this->host]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invitation');
    }
}
