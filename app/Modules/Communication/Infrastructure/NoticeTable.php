<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Communication\Contracts\DeliveryState;
use App\Modules\Communication\Contracts\Notice;
use App\Modules\Communication\Contracts\NoticePreferences;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Domain\NoticeRules;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingChange;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingChangeListener;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The change notices (ADR-0096 items 2 to 5, 7 and 10): written per recipient from the booking
 * change events, inside the consumer's transaction and once per account, booking and revision; read,
 * marked and deleted by their recipient alone.
 */
final readonly class NoticeTable implements BookingChangeListener, Notices
{
    public const string TABLE = 'change_notices';

    /** The key of the booking change events in the outbox (ADR-0059 item 2). */
    private const string EVENTS = 'booking.changed:';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private Bookings $bookings,
        private Accounts $accounts,
        private NoticePreferences $preferences,
    ) {}

    public function changed(BookingChange $change): void
    {
        $this->write($change, null);
    }

    public function inbox(int $account): array
    {
        return array_values(array_map(self::read(...), $this->db()->table(self::TABLE)
            ->where('account_id', $account)->where('in_inbox', true)
            ->orderByDesc('changed_at')->orderByDesc('id')
            ->get()->all()));
    }

    public function unread(int $account): int
    {
        return $this->db()->table(self::TABLE)->where('account_id', $account)->where('in_inbox', true)->whereNull('read_at')->count();
    }

    public function find(int $notice, int $account): ?Notice
    {
        $row = $this->db()->table(self::TABLE)->where('id', $notice)->where('account_id', $account)->where('in_inbox', true)->first();

        return $row === null ? null : self::read($row);
    }

    public function markRead(int $notice, int $account): void
    {
        $this->db()->table(self::TABLE)->where('id', $notice)->where('account_id', $account)->whereNull('read_at')->update(['read_at' => $this->clock->now()]);
    }

    public function delete(int $notice, int $account): bool
    {
        return $this->db()->table(self::TABLE)->where('id', $notice)->where('account_id', $account)->where('in_inbox', true)->delete() > 0;
    }

    public function deleteBooking(int $booking, int $account): int
    {
        return $this->db()->table(self::TABLE)->where('booking_id', $booking)->where('account_id', $account)->where('in_inbox', true)->delete();
    }

    public function rebuild(int $account, int $days): int
    {
        $since = $this->clock->now()->modify("-{$days} days");
        $before = $this->db()->table(self::TABLE)->where('account_id', $account)->count();
        $this->db()->transaction(function () use ($account, $since): void {
            $events = $this->db()->table(OutboxTable::TABLE)
                ->where('message_key', 'like', self::EVENTS.'%')->where('created_at', '>=', $since)
                ->orderBy('id')->pluck('payload')->all();
            foreach ($events as $payload) {
                $change = self::event(is_string($payload) ? $payload : '');
                if ($change !== null) {
                    $this->write($change, $account);
                }
            }
        });
        $written = $this->db()->table(self::TABLE)->where('account_id', $account)->count() - $before;
        $this->audit->record('notices.rebuilt', 'account', $account, null, ['days' => $days, 'written' => $written]);

        return $written;
    }

    /** Writes the notices of one change, for every recipient or for one account only. */
    private function write(BookingChange $change, ?int $only): void
    {
        if (! NoticeRules::notifies($change->change->value)) {
            return;
        }
        $booking = $this->bookings->find($change->booking);
        if ($booking === null) {
            return;
        }
        $persons = NoticeRules::recipients($change->change->value, [
            'organizer' => $booking->organizer,
            'contributors' => $booking->contributors,
            'roles' => self::holders($booking->roles),
            'services' => self::holders($booking->services),
        ], $change->changes);
        if ($persons === []) {
            return;
        }
        $now = $this->clock->now();
        foreach ($this->accounts->all() as $account) {
            if ($account->status !== AccountStatus::Active || ! in_array($account->personId, $persons, true) || ($only !== null && $account->id !== $only)) {
                continue;
            }
            $settings = $this->preferences->of($account->id);
            if (! $settings->inApp && ! $settings->digest) {
                continue;
            }
            $internal = $this->bookings->access($booking, $account->id)->internal;
            // Written once per account, booking and revision (FR-NTF-019).
            $this->db()->table(self::TABLE)->insertOrIgnore([
                'account_id' => $account->id,
                'booking_id' => $change->booking,
                'revision' => $change->revision,
                'change' => $change->change->value,
                'changes' => json_encode(NoticeRules::disclosed($change->changes, $internal, $booking->contactInternalOnly), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'author_account_id' => $change->account,
                'changed_at' => $change->at,
                'in_inbox' => $settings->inApp,
                'digest_state' => ($settings->digest ? DeliveryState::Pending : DeliveryState::Suppressed)->value,
                'created_at' => $now,
            ]);
        }
    }

    /** A booking change event as the outbox holds it, or null when it is not one. */
    private static function event(string $payload): ?BookingChange
    {
        $fields = json_decode($payload, true);
        if (! is_array($fields) || ! is_int($fields['booking'] ?? null) || ! is_int($fields['revision'] ?? null)) {
            return null;
        }
        $kind = BookingKind::tryFrom(is_string($fields['kind'] ?? null) ? $fields['kind'] : '');
        $change = BookingChangeKind::tryFrom(is_string($fields['change'] ?? null) ? $fields['change'] : '');
        $at = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', is_string($fields['at'] ?? null) ? $fields['at'] : '', new DateTimeZone('UTC'));
        if ($kind === null || $change === null || $at === false) {
            return null;
        }
        $changes = [];
        foreach (is_array($fields['changes'] ?? null) ? $fields['changes'] : [] as $attribute => $pair) {
            if (is_string($attribute) && is_array($pair) && array_key_exists(0, $pair) && array_key_exists(1, $pair)) {
                $changes[$attribute] = [$pair[0], $pair[1]];
            }
        }

        return new BookingChange($fields['booking'], $fields['revision'], $kind, $change, $changes, is_int($fields['account'] ?? null) ? $fields['account'] : null, $at);
    }

    /** A stored notice as its recipient reads it. */
    public static function read(object $row): Notice
    {
        $fields = get_object_vars($row);
        $changes = json_decode(is_string($fields['changes'] ?? null) ? $fields['changes'] : '[]', true);

        return new Notice(
            self::int($fields['id'] ?? null),
            self::int($fields['booking_id'] ?? null),
            self::int($fields['revision'] ?? null),
            is_string($fields['change'] ?? null) ? $fields['change'] : '',
            is_array($changes) ? array_filter($changes, is_string(...), ARRAY_FILTER_USE_KEY) : [],
            is_numeric($fields['author_account_id'] ?? null) ? (int) $fields['author_account_id'] : null,
            new DateTimeImmutable(is_string($fields['changed_at'] ?? null) ? $fields['changed_at'] : 'now', new DateTimeZone('UTC')),
            ($fields['read_at'] ?? null) !== null,
        );
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    /**
     * @param  list<BookingAssignment>  $assignments
     * @return list<int|null>
     */
    private static function holders(array $assignments): array
    {
        return array_map(static fn (BookingAssignment $assignment): ?int => $assignment->person, $assignments);
    }
}
