<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\Accounts\Contracts\InvitationNotValid;
use App\Modules\Accounts\Contracts\Invitations;
use App\Modules\Accounts\Contracts\InvitationState;
use App\Modules\Accounts\Contracts\InvitationSummary;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Outbox\Outbox;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * The tenant's `account_invitations` (ADR-0037): an invitation is added with its outbox message in
 * one transaction, mailed by `SendInvitation`, and accepted once by the token whose hash it holds.
 */
final readonly class InvitationStore implements Invitations
{
    public const string TABLE = 'account_invitations';

    public const string DAYS_SETTING = 'accounts.invitation_days';

    public const int DEFAULT_DAYS = 7;

    public const int MAXIMUM_DAYS = 30;

    public function __construct(
        private AccountStore $accounts,
        private HolderIdentity $holders,
        private Outbox $outbox,
        private AuditTrail $audit,
        private TenantSettings $settings,
        private Clock $clock,
    ) {}

    public function invite(int $personId, string $language, ?int $invitedBy): int
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new InvalidArgumentException("The language {$language} is not shipped.");
        }
        if (Account::query()->where('person_id', $personId)->toBase()->exists()) {
            throw new InvalidArgumentException("Person {$personId} already holds an account.");
        }

        return DB::transaction(function () use ($personId, $language, $invitedBy): int {
            $now = $this->clock->now();
            $this->open()->where('person_id', $personId)->update(['withdrawn_at' => $now]);
            $days = $this->days();
            $id = DB::table(self::TABLE)->insertGetId([
                'person_id' => $personId,
                'language' => $language,
                'invited_by' => $invitedBy,
                'created_at' => $now,
                'expires_at' => $now->modify("+{$days} days"),
            ]);
            $this->outbox->add("accounts.invitation:{$id}", SendInvitation::class, ['invitation' => $id]);
            $this->audit->record('accounts.invited', 'person', $personId, null, ['invitation' => $id, 'language' => $language, 'days' => $days]);

            return $id;
        });
    }

    public function inviteNewPerson(string $firstName, string $lastName, string $email, string $language, ?int $invitedBy): int
    {
        return DB::transaction(fn (): int => $this->invite($this->holders->register($firstName, $lastName, $email), $language, $invitedBy));
    }

    public function pending(): array
    {
        $newest = DB::table(self::TABLE)->selectRaw('MAX(id)')->groupBy('person_id');
        $rows = DB::table(self::TABLE)
            ->whereIn('id', $newest)
            ->whereNull('accepted_at')
            ->whereNotExists(static fn (Builder $query): Builder => $query->from('accounts')->whereColumn('accounts.person_id', self::TABLE.'.person_id'))
            ->orderByDesc('id')
            ->get();

        return array_values($rows->map(fn (object $row): InvitationSummary => $this->summary($row))->all());
    }

    public function withdraw(int $invitation): void
    {
        DB::transaction(function () use ($invitation): void {
            $row = $this->open()->where('id', $invitation)->first();
            if ($row !== null && $this->open()->where('id', $invitation)->update(['withdrawn_at' => $this->clock->now()]) === 1) {
                $this->audit->record('accounts.invitation-withdrawn', 'person', self::int($row->person_id ?? null), null, ['invitation' => $invitation]);
            }
        });
    }

    public function sendAgain(int $invitation, ?int $invitedBy): int
    {
        $row = DB::table(self::TABLE)->find($invitation) ?? throw new InvalidArgumentException("There is no invitation {$invitation}.");
        $fields = get_object_vars((object) $row);

        return $this->invite(self::int($fields['person_id'] ?? null), is_string($fields['language'] ?? null) ? $fields['language'] : 'en', $invitedBy);
    }

    public function forToken(#[SensitiveParameter] string $token): ?InvitationSummary
    {
        $row = $this->open()->where('token_hash', self::hash($token))->first();

        return $row === null ? null : $this->summary($row);
    }

    public function accept(#[SensitiveParameter] string $token, string $username, #[SensitiveParameter] string $password): array
    {
        $invitation = $this->forToken($token) ?? throw InvitationNotValid::token();
        $refusals = $this->accounts->refusals($invitation->personId, $username, $password);
        if ($refusals !== []) {
            return $refusals;
        }
        DB::transaction(function () use ($invitation, $username, $password): void {
            // Accepted once: the statement names the open state it starts from.
            $closed = $this->open()->where('id', $invitation->id)->update(['accepted_at' => $this->clock->now(), 'token_hash' => null]);
            if ($closed !== 1 || DB::table('accounts')->where('person_id', $invitation->personId)->lockForUpdate()->exists()) {
                throw InvitationNotValid::token();
            }
            $account = $this->accounts->open($invitation->personId, $username, $password, AccountStatus::Active);
            $this->audit->record('accounts.invitation-accepted', 'account', $account, null, ['invitation' => $invitation->id]);
        });

        return [];
    }

    /**
     * Makes the token of an open invitation that is about to be mailed and stores only its hash.
     * Returns the token, or null when the invitation is no longer open.
     */
    public function issueToken(int $invitation): ?string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $issued = $this->open()->where('id', $invitation)->update(['token_hash' => self::hash($token), 'sent_at' => $this->clock->now()]);

        return $issued === 1 ? $token : null;
    }

    public function lifetimeDays(): int
    {
        return $this->days();
    }

    public function days(): int
    {
        $value = $this->settings->get(self::DAYS_SETTING);
        $days = $value !== null && ctype_digit($value) ? (int) $value : self::DEFAULT_DAYS;

        return min(self::MAXIMUM_DAYS, max(1, $days));
    }

    /** The invitations that can still be accepted. */
    private function open(): Builder
    {
        return DB::table(self::TABLE)
            ->whereNull('accepted_at')
            ->whereNull('withdrawn_at')
            ->where('expires_at', '>', $this->clock->now());
    }

    private function summary(object $row): InvitationSummary
    {
        $fields = get_object_vars($row);
        $expires = self::time($fields['expires_at'] ?? null) ?? 0;
        $state = match (true) {
            ($fields['accepted_at'] ?? null) !== null => InvitationState::Accepted,
            ($fields['withdrawn_at'] ?? null) !== null => InvitationState::Withdrawn,
            $expires <= $this->clock->now()->getTimestamp() => InvitationState::Expired,
            default => InvitationState::Open,
        };

        return new InvitationSummary(
            self::int($fields['id'] ?? null),
            self::int($fields['person_id'] ?? null),
            is_string($fields['language'] ?? null) ? $fields['language'] : 'en',
            self::time($fields['created_at'] ?? null) ?? 0,
            $expires,
            self::time($fields['sent_at'] ?? null),
            $state,
        );
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function time(mixed $value): ?int
    {
        return is_string($value) ? (new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp() : null;
    }
}
