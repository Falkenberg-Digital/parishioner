<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Domain\BookingRights;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The values and the edit right of a booking (ADR-0050 items 4 and 5, ADR-0051 item 2). */
#[CoversClass(BookingRules::class)]
#[CoversClass(BookingRights::class)]
#[CoversClass(BookingProblem::class)]
#[UsesClass(Zones::class)]
final class BookingRulesTest extends TestCase
{
    /** @return iterable<string, array{string, string|false|null}> */
    public static function lines(): iterable
    {
        yield 'kept' => ['Adventskonzert', 'Adventskonzert'];
        yield 'trimmed and joined' => ["  Advents \t konzert\n", 'Advents konzert'];
        yield 'empty' => ['  ', null];
        yield 'at the limit' => [str_repeat('é', 200), str_repeat('é', 200)];
        yield 'too long' => [str_repeat('é', 201), false];
    }

    #[DataProvider('lines')]
    #[Requirement('FR-EVT-004')]
    public function test_a_single_line_value_is_trimmed_and_limited(string $given, string|false|null $stored): void
    {
        self::assertSame($stored, BookingRules::line($given, BookingRules::TITLE_LENGTH));
    }

    /** @return iterable<string, array{string, string|false|null}> */
    public static function texts(): iterable
    {
        yield 'line breaks kept' => ["Erste Zeile\r\n\r\nZweite  Zeile\rDritte", "Erste Zeile\n\nZweite  Zeile\nDritte"];
        yield 'trimmed at both ends' => ["\n  Text \n", 'Text'];
        yield 'empty' => ["\r\n ", null];
        yield 'at the limit' => [str_repeat('ü', 5000), str_repeat('ü', 5000)];
        yield 'too long' => [str_repeat('ü', 5001), false];
    }

    #[DataProvider('texts')]
    #[Requirement('FR-EVT-010')]
    #[Requirement('FR-EVT-011')]
    public function test_a_multi_line_value_keeps_its_lines_and_is_limited(string $given, string|false|null $stored): void
    {
        self::assertSame($stored, BookingRules::text($given, BookingRules::REMARKS_LENGTH));
    }

    /** @return iterable<string, array{string, ?string, ?int, array<string, string>|array{string, string}}> */
    public static function spans(): iterable
    {
        yield 'start and end' => ['2026-07-01 10:00', '2026-07-01T12:15', null, ['2026-07-01 08:00', '2026-07-01 10:15']];
        yield 'over midnight and days' => ['2026-07-01 22:00', '2026-07-03 01:00', null, ['2026-07-01 20:00', '2026-07-02 23:00']];
        yield 'a duration instead of the end' => ['2026-07-01 10:00', null, 45, ['2026-07-01 08:00', '2026-07-01 08:45']];
        yield 'a blank end and a duration' => ['2026-07-01 10:00', '  ', 1, ['2026-07-01 08:00', '2026-07-01 08:01']];
        yield 'times with spaces around' => [' 2026-07-01 10:00 ', "2026-07-01T11:00\n", null, ['2026-07-01 08:00', '2026-07-01 09:00']];
        yield 'text before a time' => ['x2026-07-01 10:00', '2026-07-01 11:00', null, ['start' => 'invalid_time']];
        yield 'text after a time' => ['2026-07-01 10:00x', '2026-07-01 11:00', null, ['start' => 'invalid_time']];
        yield 'a time without leading zeros' => ['2026-7-1 10:00', '2026-07-01 11:00', null, ['start' => 'invalid_time']];
        yield 'an end and the same duration' => ['2026-07-01 10:00', '2026-07-01 11:00', 60, ['2026-07-01 08:00', '2026-07-01 09:00']];
        yield 'an end and another duration' => ['2026-07-01 10:00', '2026-07-01 11:00', 61, ['duration' => 'duration_mismatch']];
        yield 'no start' => ['  ', '2026-07-01 11:00', null, ['start' => 'required']];
        yield 'no end' => ['2026-07-01 10:00', null, null, ['end' => 'required']];
        yield 'a start in another form' => ['01.07.2026 10:00', '2026-07-01 11:00', null, ['start' => 'invalid_time']];
        yield 'seconds' => ['2026-07-01 10:00:00', '2026-07-01 11:00', null, ['start' => 'invalid_time']];
        yield 'a day that does not exist' => ['2026-02-30 10:00', '2026-03-01 11:00', null, ['start' => 'invalid_time']];
        yield 'an unreadable end' => ['2026-07-01 10:00', 'morgen', null, ['end' => 'invalid_time']];
        yield 'an end before the start' => ['2026-07-01 10:00', '2026-07-01 09:59', null, ['end' => 'end_not_after_start']];
        yield 'an end at the start' => ['2026-07-01 10:00', '2026-07-01 10:00', null, ['end' => 'end_not_after_start']];
        yield 'no duration' => ['2026-07-01 10:00', null, 0, ['duration' => 'invalid_duration']];
        yield 'the longest duration, 366 days' => ['2026-07-01 10:00', null, 527040, ['2026-07-01 08:00', '2027-07-02 08:00']];
        yield 'a duration over a year' => ['2026-07-01 10:00', null, 527041, ['duration' => 'invalid_duration']];
        yield 'every field at once' => ['', 'x', -5, ['start' => 'required', 'end' => 'invalid_time', 'duration' => 'invalid_duration']];
        yield 'a start in the spring gap moves forward' => ['2026-03-29 02:30', '2026-03-29 04:00', null, ['2026-03-29 01:30', '2026-03-29 02:00']];
        yield 'a repeated autumn hour is the earlier' => ['2026-10-25 02:30', '2026-10-25 03:30', null, ['2026-10-25 00:30', '2026-10-25 02:30']];
    }

    /** @param array<string, string>|array{string, string} $expected */
    #[DataProvider('spans')]
    #[Requirement('FR-EVT-006')]
    #[Requirement('FR-EVT-007')]
    public function test_a_span_is_read_in_the_zone_or_refused_on_its_fields(string $start, ?string $end, ?int $duration, array $expected): void
    {
        $span = BookingRules::span($start, $end, $duration, 'Europe/Zurich');

        if (array_is_list($expected)) {
            self::assertTrue(array_is_list($span));
            self::assertInstanceOf(DateTimeImmutable::class, $span[0]);
            self::assertInstanceOf(DateTimeImmutable::class, $span[1]);
            self::assertSame($expected, [$span[0]->format('Y-m-d H:i'), $span[1]->format('Y-m-d H:i')]);
        } else {
            self::assertSame($expected, $span);
        }
    }

    /** @return iterable<string, array{bool, bool, bool, bool, bool, bool}> */
    public static function rights(): iterable
    {
        yield 'nothing' => [true, false, false, false, false, false];
        yield 'own with edit-own' => [true, true, true, false, false, true];
        yield 'own without edit-own here' => [true, true, false, false, false, false];
        yield 'edit-own without being own' => [true, false, true, false, false, false];
        yield 'edit-all for the tenant' => [false, false, false, true, false, true];
        yield 'edit-all for the parish on an event' => [true, false, false, false, true, true];
        yield 'edit-all for the parish on a rental' => [false, false, false, false, true, false];
        yield 'own rental with edit-own' => [false, true, true, false, false, true];
    }

    #[DataProvider('rights')]
    #[Requirement('FR-EVT-032')]
    #[Requirement('FR-EVT-033')]
    #[Requirement('FR-EVT-034')]
    public function test_the_edit_right(bool $event, bool $own, bool $ownReach, bool $allTenant, bool $allReach, bool $may): void
    {
        self::assertSame($may, BookingRights::mayEdit($event, $own, $ownReach, $allTenant, $allReach));
    }

    /** @return iterable<string, array{list<array{int, ?int}>, bool}> */
    public static function assignments(): iterable
    {
        yield 'none' => [[], false];
        yield 'different persons in one role' => [[[1, 7], [1, 8]], false];
        yield 'one person in different roles' => [[[1, 7], [2, 7]], false];
        yield 'a role unfilled twice' => [[[1, null], [1, null]], false];
        yield 'a person and an unfilled row' => [[[1, 7], [1, null], [1, 8]], false];
        yield 'a person twice in one role' => [[[1, 7], [2, 8], [1, 7]], true];
        yield 'the repeat at the end' => [[[3, null], [2, 5], [2, 5]], true];
    }

    /** @param list<array{int, ?int}> $pairs */
    #[DataProvider('assignments')]
    #[Requirement('FR-EVT-015')]
    public function test_a_person_holds_a_role_once(array $pairs, bool $repeats): void
    {
        self::assertSame($repeats, BookingRules::repeats($pairs));
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function occupancy(): iterable
    {
        yield 'a confirmed event' => ['event', 'confirmed', true];
        yield 'a planned event' => ['event', 'planned', false];
        yield 'a cancelled event' => ['event', 'cancelled', false];
        yield 'an event without a status' => ['event', null, false];
        yield 'a rental' => ['rental', null, true];
        yield 'a cancelled rental' => ['rental', 'cancelled', false];
        yield 'a blocked period' => ['blocked_period', null, true];
    }

    #[DataProvider('occupancy')]
    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-BKG-029')]
    #[Requirement('FR-EVT-025')]
    public function test_what_holds_its_resources(string $kind, ?string $status, bool $occupies): void
    {
        self::assertSame($occupies, BookingRules::occupies($kind, $status));
    }

    #[Requirement('FR-REG-002')]
    public function test_a_registration_deadline_is_a_wall_time_or_a_day_until_its_end(): void
    {
        $utc = static fn (DateTimeImmutable|false|null $instant): string|false|null => $instant instanceof DateTimeImmutable ? $instant->format('Y-m-d H:i') : $instant;

        self::assertNull(BookingRules::deadline('  ', 'Europe/Zurich'));
        self::assertSame('2027-03-20 17:00', $utc(BookingRules::deadline('2027-03-20T18:00', 'Europe/Zurich')));
        self::assertSame('2027-07-20 21:59', $utc(BookingRules::deadline(' 2027-07-20 ', 'Europe/Zurich')));
        self::assertFalse(BookingRules::deadline('2027-02-30', 'Europe/Zurich'));
        self::assertFalse(BookingRules::deadline('soon', 'Europe/Zurich'));
        self::assertFalse(BookingRules::deadline('x2027-03-20', 'Europe/Zurich'));
    }

    public function test_the_limits_are_the_contracts(): void
    {
        self::assertSame(
            [Bookings::TITLE_LENGTH, Bookings::SHORT_TITLE_LENGTH, Bookings::TOPIC_LENGTH, Bookings::DESCRIPTION_LENGTH, Bookings::REMARKS_LENGTH, Bookings::PARTY_NAME_LENGTH, Bookings::PARTY_CONTACT_LENGTH, Bookings::BLOCK_NOTE_LENGTH, Bookings::ROLE_NOTE_LENGTH, Bookings::SERVICE_NOTE_LENGTH],
            [BookingRules::TITLE_LENGTH, BookingRules::SHORT_TITLE_LENGTH, BookingRules::TOPIC_LENGTH, BookingRules::DESCRIPTION_LENGTH, BookingRules::REMARKS_LENGTH, BookingRules::PARTY_NAME_LENGTH, BookingRules::PARTY_CONTACT_LENGTH, BookingRules::BLOCK_NOTE_LENGTH, BookingRules::ROLE_NOTE_LENGTH, BookingRules::SERVICE_NOTE_LENGTH],
        );
    }

    public function test_every_problem_names_its_text(): void
    {
        foreach (BookingProblem::cases() as $problem) {
            self::assertSame('bookings.problem.'.$problem->value, $problem->message());
        }
    }
}
