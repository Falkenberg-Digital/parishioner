<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Domain\EventPeriods;
use App\Modules\Communication\Domain\PostPeriods;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The period of an event post derived from its modes and its booking (FR-PUB-035 to FR-PUB-039, ADR-0099 item 13). */
#[CoversClass(EventPeriods::class)]
#[UsesClass(PostPeriods::class)]
#[UsesClass(Zones::class)]
final class EventPeriodsTest extends TestCase
{
    private const string ZONE = 'Europe/Zurich';

    private static function local(string $wall): DateTimeImmutable
    {
        return Zones::instant($wall, self::ZONE);
    }

    private static function wall(DateTimeImmutable $instant): string
    {
        return Zones::wallTime($instant, self::ZONE);
    }

    #[Requirement('FR-PUB-036')]
    public function test_an_immediate_start_is_the_first_finish_or_else_now(): void
    {
        $booking = self::local('2027-05-01 10:00:00');
        $finished = self::local('2027-04-02 08:15:00');
        $now = self::local('2027-04-03 09:00:00');

        self::assertEquals($finished, EventPeriods::starts(EventPeriods::IMMEDIATE, '2027-01-01', '07:00', 3, $booking, $finished, $now, self::ZONE));
        self::assertEquals($now, EventPeriods::starts(EventPeriods::IMMEDIATE, null, null, 0, $booking, null, $now, self::ZONE));
    }

    #[Requirement('FR-PUB-036')]
    public function test_a_fixed_start_is_its_date_and_time_in_the_tenant_zone(): void
    {
        $booking = self::local('2027-05-01 10:00:00');
        $now = self::local('2027-04-03 09:00:00');

        self::assertSame('2027-04-10 18:30:00', self::wall(EventPeriods::starts(EventPeriods::FIXED, '2027-04-10', '18:30', 0, $booking, $now, $now, self::ZONE)));
        self::assertSame('2027-04-10 00:00:00', self::wall(EventPeriods::starts(EventPeriods::FIXED, '2027-04-10', null, 0, $booking, null, $now, self::ZONE)));
    }

    #[Requirement('FR-PUB-036')]
    #[Requirement('FR-PUB-039')]
    public function test_a_relative_start_keeps_the_booking_time_of_day_across_both_clock_changes(): void
    {
        $now = self::local('2027-01-01 00:00:00');
        // The booking lies after the spring change; fourteen days before lies before it.
        $spring = self::local('2027-04-04 10:00:00');
        self::assertSame('2027-03-21 10:00:00', self::wall(EventPeriods::starts(EventPeriods::RELATIVE, null, null, -14, $spring, null, $now, self::ZONE)));
        // And across the autumn change, three days after.
        $autumn = self::local('2027-10-29 19:30:00');
        self::assertSame('2027-11-01 19:30:00', self::wall(EventPeriods::starts(EventPeriods::RELATIVE, null, null, 3, $autumn, null, $now, self::ZONE)));
        self::assertSame('2027-10-29 19:30:00', self::wall(EventPeriods::shifted($autumn, 0, self::ZONE)));
    }

    #[Requirement('FR-PUB-037')]
    public function test_an_end_is_the_booking_start_or_a_fixed_moment(): void
    {
        $booking = self::local('2027-05-01 10:00:00');

        self::assertEquals($booking, EventPeriods::ends(EventPeriods::BOOKING_START, '2027-06-01', '12:00', $booking, self::ZONE));
        self::assertSame('2027-04-20 12:00:00', self::wall(EventPeriods::ends(EventPeriods::FIXED, '2027-04-20', '12:00', $booking, self::ZONE)));
        // A day without a time ends when the next day begins.
        self::assertSame('2027-04-21 00:00:00', self::wall(EventPeriods::ends(EventPeriods::FIXED, '2027-04-20', null, $booking, self::ZONE)));
    }

    #[Requirement('FR-REG-004')]
    public function test_an_end_at_the_registration_deadline_is_the_deadline(): void
    {
        $booking = self::local('2027-05-01 10:00:00');
        $deadline = self::local('2027-04-25 18:00:00');

        self::assertEquals($deadline, EventPeriods::ends(EventPeriods::REGISTRATION_DEADLINE, null, null, $booking, self::ZONE, $deadline));
        self::assertEquals($booking, EventPeriods::ends(EventPeriods::REGISTRATION_DEADLINE, null, null, $booking, self::ZONE));
        self::assertEquals($booking, EventPeriods::ends(EventPeriods::BOOKING_START, null, null, $booking, self::ZONE, $deadline));
    }

    #[Requirement('FR-PUB-035')]
    public function test_the_stand_in_lead_is_the_beginning_of_the_description_with_its_spaces_collapsed(): void
    {
        self::assertSame('', EventPeriods::lead(null));
        self::assertSame('', EventPeriods::lead("  \n "));
        self::assertSame('Ein Abend mit Musik.', EventPeriods::lead("  Ein  Abend\n\nmit Musik.  "));
        $long = str_repeat('ä', EventPeriods::LEAD_FROM_DESCRIPTION - 1).' b';
        self::assertSame(str_repeat('ä', EventPeriods::LEAD_FROM_DESCRIPTION - 1), EventPeriods::lead($long));
        self::assertSame(EventPeriods::LEAD_FROM_DESCRIPTION, mb_strlen(EventPeriods::lead(str_repeat('ü', 400))));
    }

    #[Requirement('FR-PUB-039')]
    public function test_the_zone_of_the_instants_does_not_matter(): void
    {
        $booking = self::local('2027-05-01 10:00:00')->setTimezone(new DateTimeZone('UTC'));

        self::assertSame('2027-04-30 10:00:00', self::wall(EventPeriods::shifted($booking, -1, self::ZONE)));
    }
}
