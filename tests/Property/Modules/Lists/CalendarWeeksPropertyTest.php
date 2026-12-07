<?php

declare(strict_types=1);

namespace Tests\Property\Modules\Lists;

use App\Modules\Lists\Contracts\CalendarWeeks;
use DateTimeImmutable;
use DateTimeZone;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The ISO week property of the guardrails (ADR-0085 item 10): every date maps to exactly one ISO
 * week, an ISO week holds seven consecutive days, and a week of the calendar holds its day.
 */
#[CoversClass(CalendarWeeks::class)]
final class CalendarWeeksPropertyTest extends TestCase
{
    use TestTrait;

    private static function day(int $offset): string
    {
        return (new DateTimeImmutable(CalendarWeeks::FIRST_DAY, new DateTimeZone('UTC')))->modify("+{$offset} days")->format('Y-m-d');
    }

    #[Requirement('NFR-I18N-010')]
    #[Requirement('FR-CAL-036')]
    public function test_every_date_is_in_one_iso_week_of_seven_consecutive_days(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::choose(0, 36500))
            ->then(function (int $offset): void {
                $day = self::day($offset);
                $week = CalendarWeeks::iso($day);
                // The Monday of an ISO week starts a run of seven days that all carry the week, and the days around it do not.
                $monday = CalendarWeeks::days($day, 1);
                foreach ($monday as $member) {
                    self::assertSame($week, CalendarWeeks::iso($member));
                }
                self::assertNotSame($week, CalendarWeeks::iso(CalendarWeeks::moved($monday[0], '-1 day')));
                self::assertNotSame($week, CalendarWeeks::iso(CalendarWeeks::moved($monday[6], '+1 day')));
                self::assertGreaterThanOrEqual(1, $week['week']);
                self::assertLessThanOrEqual(53, $week['week']);
            });
    }

    #[Requirement('FR-CAL-036')]
    #[Requirement('FR-CAL-033')]
    public function test_a_calendar_week_holds_its_day_and_starts_on_the_first_day(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::choose(3, 36495), Generators::choose(1, 7))
            ->then(function (int $offset, int $start): void {
                $day = self::day($offset);
                $days = CalendarWeeks::days($day, $start);
                self::assertCount(7, $days);
                self::assertContains($day, $days);
                self::assertSame($start, (int) (new DateTimeImmutable($days[0]))->format('N'));
                for ($index = 1; $index < 7; $index++) {
                    self::assertSame(CalendarWeeks::moved($days[$index - 1], '+1 day'), $days[$index]);
                }
                // Every day of a week gives the same week, and so the same name.
                self::assertSame($days, CalendarWeeks::days($days[6], $start));
                self::assertSame(CalendarWeeks::named($day, $start), CalendarWeeks::named($days[0], $start));
            });
    }
}
