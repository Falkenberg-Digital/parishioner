<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Localisation\Messages;
use App\Platform\Outbox\MessageHandler;
use App\Platform\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Mails an invitation (ADR-0037 item 2): makes its token, stores only the hash and sends the link in
 * the invitation's language. It runs in the consumer's transaction, so a failed mail is retried with
 * a new token.
 */
final readonly class SendInvitation implements MessageHandler
{
    public function __construct(
        private InvitationStore $invitations,
        private HolderIdentity $holders,
        private CurrentTenant $tenant,
        private TenantRegistry $registry,
    ) {}

    public function handle(string $key, array $payload): void
    {
        $id = is_int($payload['invitation'] ?? null) ? $payload['invitation'] : 0;
        $row = get_object_vars((object) DB::table(InvitationStore::TABLE)->find($id));
        $person = is_numeric($row['person_id'] ?? null) ? (int) $row['person_id'] : 0;
        $email = $this->holders->emailOf($person);
        if ($email === null) {
            return;
        }
        $token = $this->invitations->issueToken($id);
        if ($token === null) {
            // Withdrawn or expired before the drain came to it.
            return;
        }
        $language = is_string($row['language'] ?? null) ? $row['language'] : 'en';
        $host = $this->registry->hosts($this->tenant->get())[0] ?? '';
        $scheme = parse_url(config()->string('app.url'), PHP_URL_SCHEME);
        Mail::to($email)->locale(Messages::catalogueFor($language))->send(new InvitationMail(
            $this->holders->nameOf($person) ?? '',
            $host,
            (is_string($scheme) ? $scheme : 'https')."://{$host}/invitation/{$token}",
            $this->invitations->days(),
        ));
    }
}
