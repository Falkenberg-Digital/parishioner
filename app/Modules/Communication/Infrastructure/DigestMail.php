<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The daily digest (FR-NTF-010, ADR-0096 item 8): plain text, in the recipient's language, grouped by booking. */
final class DigestMail extends Mailable
{
    /** @param list<array{booking: int, title: ?string, notices: list<array{id: int, summary: string, lines: list<string>, read: bool, at: string}>}> $groups */
    public function __construct(
        public readonly array $groups,
        public readonly string $host,
        public readonly string $inbox,
        public readonly int $count,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: trans_choice('mail.digest.subject', $this->count, ['count' => $this->count, 'host' => $this->host]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.digest');
    }
}
