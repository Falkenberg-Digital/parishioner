<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Domain\PostPeriods;
use App\Modules\Communication\Domain\PostRules;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The publication period of a post in the tenant's time zone and the state it gives (FR-PUB-005 to FR-PUB-013, ADR-0099 items 2 and 3). */
#[CoversClass(PostPeriods::class)]
#[CoversClass(PostRules::class)]
#[CoversClass(PostMoment::class)]
#[UsesClass(Zones::class)]
final class PostPeriodsTest extends TestCase
{
    private const string ZONE = 'Europe/Zurich';

    private static function utc(string $instant): string
    {
        return (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i');
    }

    private static function at(DateTimeImmutable $instant): string
    {
        return $instant->format('Y-m-d H:i');
    }

    #[Requirement('FR-PUB-006')]
    public function test_a_start_without_a_time_is_the_beginning_of_its_day_across_both_clock_changes(): void
    {
        self::assertSame('2027-03-27 23:00', self::at(PostPeriods::starts('2027-03-28', null, self::ZONE)));
        self::assertSame('2027-10-30 22:00', self::at(PostPeriods::starts('2027-10-31', null, self::ZONE)));
        self::assertSame('2027-03-28 01:30', self::at(PostPeriods::starts('2027-03-28', '03:30', self::ZONE)));
        self::assertSame('2027-10-31 00:30', self::at(PostPeriods::starts('2027-10-31', '02:30', self::ZONE)), 'The earlier of a repeated hour.');
    }

    #[Requirement('FR-PUB-005')]
    public function test_an_end_without_a_time_is_the_end_of_its_day_and_an_end_with_a_time_is_that_moment(): void
    {
        self::assertSame('2027-03-28 22:00', self::at(PostPeriods::ends('2027-03-01', null, '2027-03-28', null, self::ZONE)));
        self::assertSame('2027-03-28 16:15', self::at(PostPeriods::ends('2027-03-01', null, '2027-03-28', '18:15', self::ZONE)));
        self::assertTrue(PostPeriods::ordered('2027-03-01', null, '2027-03-01', null, self::ZONE), 'A one-day period.');
        self::assertFalse(PostPeriods::ordered('2027-03-02', null, '2027-03-01', null, self::ZONE));
        self::assertFalse(PostPeriods::ordered('2027-03-01', '10:00', '2027-03-01', '10:00', self::ZONE));
        self::assertTrue(PostPeriods::ordered('2027-03-01', '10:00', null, null, self::ZONE));
    }

    #[Requirement('FR-PUB-007')]
    public function test_without_an_end_a_post_ends_twelve_months_after_its_start(): void
    {
        self::assertSame(self::utc('2028-10-31 10:00 Europe/Zurich'), self::at(PostPeriods::ends('2027-10-31', '10:00', null, null, self::ZONE)));
        self::assertSame(self::utc('2028-03-28 00:00 Europe/Zurich'), self::at(PostPeriods::ends('2027-03-28', null, null, null, self::ZONE)));
        self::assertSame(self::utc('2028-02-28 00:00 Europe/Zurich'), self::at(PostPeriods::ends('2027-02-28', null, null, null, self::ZONE)), 'Twelve months later, not 365 days.');
        self::assertSame(self::utc('2029-02-28 00:00 Europe/Zurich'), self::at(PostPeriods::ends('2028-02-29', null, null, null, self::ZONE)), 'The last day of the month when the day is missing.');
    }

    #[Requirement('FR-PUB-009')]
    #[Requirement('FR-PUB-010')]
    #[Requirement('FR-PUB-012')]
    #[Requirement('FR-PUB-013')]
    public function test_the_state_follows_the_status_and_the_clock(): void
    {
        $starts = new DateTimeImmutable('2027-05-01 08:00');
        $ends = new DateTimeImmutable('2027-05-10 08:00');
        $state = static fn (string $status, string $now): string => PostPeriods::state($status, $starts, $ends, new DateTimeImmutable($now));

        self::assertSame('draft', $state('draft', '2027-05-05 08:00'), 'A draft inside its period is never published.');
        self::assertSame('scheduled', $state('finished', '2027-05-01 07:59:59'));
        self::assertSame('published', $state('finished', '2027-05-01 08:00'));
        self::assertSame('published', $state('finished', '2027-05-10 07:59:59'));
        self::assertSame('archived', $state('finished', '2027-05-10 08:00'), 'Ended is archived, whether the task ran or not.');
        self::assertSame('archived', $state('archived', '2027-05-05 08:00'));
        self::assertSame('draft', $state('draft', '2027-06-01 08:00'), 'A draft stays a draft.');
        self::assertSame(array_map(static fn (PostState $state): string => $state->value, PostState::cases()), [PostPeriods::DRAFT, PostPeriods::SCHEDULED, PostPeriods::PUBLISHED, PostPeriods::ARCHIVED]);
    }

    #[Requirement('FR-PUB-001')]
    #[Requirement('FR-PUB-002')]
    public function test_the_values_of_a_post_are_cleaned_and_checked(): void
    {
        self::assertSame(['title' => 'Ein Titel', 'lead' => "Zeile\nZeile", 'author' => null, 'credit' => null], PostRules::clean("  Ein \n Titel ", "Zeile\r\nZeile ", ' ', 'Foto', false, true, null, 6));
        self::assertSame('title_missing', PostRules::clean(' ', 'Lead', null, null, false, true, null, 6));
        self::assertSame('lead_missing', PostRules::clean('Titel', ' ', null, null, false, true, null, 6));
        self::assertSame('credit_missing', PostRules::clean('Titel', 'Lead', null, ' ', true, true, null, 6));
        self::assertSame('end_before_start', PostRules::clean('Titel', 'Lead', null, null, false, false, null, 6));
        self::assertSame('position_above_slots', PostRules::clean('Titel', 'Lead', null, null, false, true, 7, 6));
        self::assertSame('position_above_slots', PostRules::clean('Titel', 'Lead', null, null, false, true, 0, 6));
        self::assertSame(['title' => 'T', 'lead' => 'L', 'author' => 'Maria Muster', 'credit' => 'Foto: Pfarrei'], PostRules::clean('T', 'L', ' Maria  Muster ', ' Foto:  Pfarrei', true, true, 1, 1));
        self::assertIsArray(PostRules::clean('T', 'L', null, null, false, true, 6, 6), 'The last slot can be held.');
        self::assertSame('position_above_slots', PostRules::clean('Titel', 'Lead', null, null, false, true, 2, 1));
        self::assertSame([NewsPosts::TITLE_LENGTH, NewsPosts::LEAD_LENGTH, NewsPosts::AUTHOR_LENGTH, NewsPosts::CREDIT_LENGTH], [PostRules::TITLE_LENGTH, PostRules::LEAD_LENGTH, PostRules::AUTHOR_LENGTH, PostRules::CREDIT_LENGTH]);
    }

    /** Lengths count characters, not bytes: an umlaut is one. */
    #[Requirement('FR-PUB-001')]
    #[Requirement('FR-PUB-002')]
    public function test_each_value_may_be_as_long_as_its_limit_and_no_longer(): void
    {
        $long = static fn (int $length): string => str_repeat('ä', $length);
        $clean = static fn (string $title = 'T', string $lead = 'L', string $author = '', string $credit = 'C'): array|string => PostRules::clean($title, $lead, $author, $credit, true, true, null, 6);

        self::assertIsArray($clean(title: $long(PostRules::TITLE_LENGTH), lead: $long(PostRules::LEAD_LENGTH), author: $long(PostRules::AUTHOR_LENGTH), credit: $long(PostRules::CREDIT_LENGTH)));
        self::assertSame('title_too_long', $clean(title: $long(PostRules::TITLE_LENGTH + 1)));
        self::assertSame('lead_too_long', $clean(lead: $long(PostRules::LEAD_LENGTH + 1)));
        self::assertSame('author_too_long', $clean(author: $long(PostRules::AUTHOR_LENGTH + 1)));
        self::assertSame('credit_too_long', $clean(credit: $long(PostRules::CREDIT_LENGTH + 1)));
    }

    public function test_a_moment_is_a_date_with_an_optional_time_of_day(): void
    {
        self::assertNull(PostMoment::parse('2027-02-30', null));
        self::assertNull(PostMoment::parse('2027-02-03', '24:00'));
        self::assertNull(PostMoment::parse('3.2.2027', null));
        self::assertEquals(new PostMoment('2027-02-03', '09:05'), PostMoment::parse('2027-02-03', '09:05'));
        self::assertEquals(new PostMoment('2027-02-03', null), PostMoment::parse('2027-02-03', ''));
    }
}
