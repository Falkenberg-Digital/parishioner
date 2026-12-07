<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\ScopedToken;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\PersonalAssignment;
use App\Modules\Lists\Contracts\PersonalPage;
use App\Modules\Lists\Contracts\PersonalPageAddress;
use App\Modules\Lists\Contracts\PersonalPages;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\FactTest;
use DateTimeImmutable;
use SensitiveParameter;

/**
 * Personal pages on the access tokens of Accounts and the booking query of Scheduling (ADR-0084):
 * the token of a page has the scope `person:{id}`, and a person has one working token at a time.
 */
final readonly class PersonalPageKeeping implements PersonalPages
{
    private const string SCOPE = 'person:';

    /** The months a page shows after the current one (default of OQ-036). */
    private const int MONTHS_AHEAD = 3;

    public function __construct(
        private AccessTokens $tokens,
        private People $people,
        private BookingSearch $search,
        private Bookings $bookings,
        private LocalTime $time,
    ) {}

    public function issue(ListReader $actor, int $person): ?IssuedToken
    {
        $name = $this->people->displayName($person);
        if ($name === null || ! self::may($actor, $person)) {
            return null;
        }

        return $this->tokens->issueOnly($actor->account, TokenKind::PersonalPage, self::SCOPE.$person, mb_substr($name, 0, 100));
    }

    public function revoke(ListReader $actor, int $person): ?int
    {
        return self::may($actor, $person) ? $this->tokens->revokeScope(TokenKind::PersonalPage, self::SCOPE.$person) : null;
    }

    public function address(int $person): ?PersonalPageAddress
    {
        $tokens = $this->tokens->working(TokenKind::PersonalPage, self::SCOPE.$person);

        return $tokens === [] ? null : self::addressOf($tokens[0], $person);
    }

    public function addresses(): array
    {
        $addresses = [];
        foreach ($this->tokens->working(TokenKind::PersonalPage) as $token) {
            $person = self::person($token->scope);
            if ($person !== null) {
                $addresses[] = self::addressOf($token, $person);
            }
        }

        return $addresses;
    }

    public function open(#[SensitiveParameter] string $token): ?PersonalPage
    {
        $use = $this->tokens->identify($token, TokenKind::PersonalPage);
        $person = $use === null ? null : self::person($use->scope);
        if ($use === null || $person === null || $this->people->displayName($person) === null) {
            return null;
        }
        $first = new DateTimeImmutable(substr($this->time->today(), 0, 7).'-01');
        $after = $first->modify('+'.(self::MONTHS_AHEAD + 1).' months');
        $query = new BookingQuery(BookingKind::cases(), BookingCondition::all(
            BookingCondition::any(
                BookingCondition::test(BookingFact::Organizer, FactTest::Is, [$person]),
                BookingCondition::test(BookingFact::Contributors, FactTest::Is, [$person]),
                BookingCondition::test(BookingFact::RoleHolders, FactTest::Is, [$person]),
                BookingCondition::test(BookingFact::ServiceResponsibles, FactTest::Is, [$person]),
            ),
            BookingCondition::test(BookingFact::Start, FactTest::From, [$this->time->utc($first->format('Y-m-d').' 00:00')]),
            BookingCondition::test(BookingFact::Start, FactTest::Before, [$this->time->utc($after->format('Y-m-d').' 00:00')]),
            BookingCondition::not(BookingCondition::test(BookingFact::Status, FactTest::Is, [EventStatus::Cancelled->value])),
        ), [new BookingOrder(BookingFact::Start)]);
        $ids = $this->search->page($query, 0, self::MAX_SHOWN + 1);

        return new PersonalPage(
            $person,
            $first->format('Y-m-d'),
            $after->modify('-1 day')->format('Y-m-d'),
            array_map(static fn (Booking $booking): PersonalAssignment => self::assignment($booking, $person), $this->bookings->some(array_slice($ids, 0, self::MAX_SHOWN))),
            count($ids) > self::MAX_SHOWN,
            $use->expiresAt,
        );
    }

    /** The person's own account and an administrator look after an address (ADR-0084 items 2 and 4). */
    private static function may(ListReader $actor, int $person): bool
    {
        return $actor->administers || $actor->person === $person;
    }

    private static function assignment(Booking $booking, int $person): PersonalAssignment
    {
        return new PersonalAssignment(
            $booking->title,
            $booking->startsAt,
            $booking->endsAt,
            $booking->rooms,
            $booking->organizer === $person,
            in_array($person, $booking->contributors, true),
            self::held($booking->roles, $person),
            self::held($booking->services, $person),
        );
    }

    /**
     * The catalog entries of the assignments the person has, each once.
     *
     * @param  list<BookingAssignment>  $assignments
     * @return list<int>
     */
    private static function held(array $assignments, int $person): array
    {
        $entries = [];
        foreach ($assignments as $assignment) {
            if ($assignment->person === $person && ! in_array($assignment->entry, $entries, true)) {
                $entries[] = $assignment->entry;
            }
        }

        return $entries;
    }

    private static function addressOf(ScopedToken $token, int $person): PersonalPageAddress
    {
        return new PersonalPageAddress($person, $token->account, $token->createdAt, $token->expiresAt, $token->lastUsedAt, $token->issuerActive);
    }

    private static function person(string $scope): ?int
    {
        return preg_match('/^person:([1-9]\d*)$/', $scope, $found) === 1 ? (int) $found[1] : null;
    }
}
