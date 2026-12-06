<?php

declare(strict_types=1);

namespace Tests\Property\Modules\Scheduling;

use App\Modules\Scheduling\Domain\SeriesRules;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The series-expansion property of the guardrails: a rule yields occurrences in strictly increasing
 * order, each at the intended local wall time in the series zone across daylight-saving changes (a
 * wall time in a gap moves forward by the gap, ADR-0038 item 5), and expanding twice gives the same
 * result (ADR-0058 item 4).
 */
#[CoversClass(SeriesRules::class)]
#[UsesClass(Zones::class)]
#[Requirement('FR-SER-006')]
#[Requirement('FR-SER-011')]
#[Requirement('NFR-I18N-009')]
final class SeriesExpansionPropertyTest extends TestCase
{
    use TestTrait;

    private const array ZONES = ['Europe/Zurich', 'America/New_York', 'Australia/Lord_Howe', 'America/Santiago', 'Asia/Tehran', 'Pacific/Apia'];

    public function test_occurrences_rise_strictly_keep_their_wall_time_and_expand_the_same_twice(): void
    {
        $this->limitTo(PropertyRuns::count())->forAll(
            Generators::elements(...self::ZONES),
            Generators::choose(0, 3 * 365),
            Generators::choose(0, 95),
            Generators::choose(15, 600),
            Generators::choose(1, 45),
            Generators::choose(1, 199),
        )->then(function (string $zone, int $day, int $quarter, int $minutes, int $interval, int $count): void {
            $first = (new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC')))->modify("+{$day} days");
            $startWall = $first->modify('+'.($quarter * 15).' minutes');
            $start = $startWall->format('Y-m-d H:i');
            $end = $startWall->modify("+{$minutes} minutes")->format('Y-m-d H:i');
            // At most 200 dates and two years, the limits of the rule.
            $last = $first->modify('+'.min($interval * $count + $day % $interval, 730).' days')->format('Y-m-d');
            $dates = SeriesRules::dates($first->format('Y-m-d'), $interval, $last);
            self::assertIsArray($dates);
            self::assertSame($dates, SeriesRules::dates($first->format('Y-m-d'), $interval, $last), 'Expanding twice gives the same dates.');

            $previous = null;
            foreach ($dates as $date) {
                [$from, $until] = SeriesRules::occurrence($date, $start, $end);
                self::assertSame([$date, substr($start, 11)], [substr($from, 0, 10), substr($from, 11)], 'Each occurrence starts at the source time on its date.');
                $instant = Zones::instant($from.':00', $zone);
                $shown = substr(Zones::wallTime($instant, $zone), 0, 16);
                if ($shown !== $from) {
                    // Only a wall time in a gap moves, and only forward by less than the gap.
                    self::assertGreaterThan($from, $shown, "{$zone} {$from}");
                    self::assertLessThan(3_600 * 2, (new DateTimeImmutable($shown))->getTimestamp() - (new DateTimeImmutable($from))->getTimestamp());
                }
                self::assertGreaterThan($from, $until, 'An occurrence ends after its wall start.');
                if ($previous !== null) {
                    self::assertGreaterThan($previous, $instant->getTimestamp(), "{$zone}: occurrences rise strictly.");
                }
                $previous = $instant->getTimestamp();
            }
        });
    }
}
