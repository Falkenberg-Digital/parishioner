<?php

declare(strict_types=1);

namespace Tests\Property\Platform;

use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The round trip of ADR-0038 item 5: an instant becomes a wall time and back. The way back gives
 * the same instant, or, for a wall time that occurs twice, the earlier one with the same wall time.
 */
#[CoversClass(Zones::class)]
#[Requirement('NFR-I18N-007')]
#[Requirement('NFR-I18N-009')]
final class ZonesPropertyTest extends TestCase
{
    use TestTrait;

    /** 1950-01-01 to 2050-01-01 UTC. */
    private const int FROM = -631_152_000;

    private const int UNTIL = 2_524_608_000;

    public function test_every_zone_survives_the_round_trip_across_a_century(): void
    {
        // A fixed spread of instants per zone, so every zone is visited in every run.
        $step = intdiv(self::UNTIL - self::FROM, 37);
        foreach (Zones::all() as $zone) {
            for ($seconds = self::FROM + 7_919; $seconds < self::UNTIL; $seconds += $step) {
                self::assertRoundTrip($seconds, $zone);
            }
        }
    }

    public function test_random_instants_survive_the_round_trip(): void
    {
        $this->limitTo(PropertyRuns::count())->forAll(Generators::elements(...Zones::all()), Generators::choose(self::FROM, self::UNTIL))
            ->then(function (string $zone, int $seconds): void {
                self::assertRoundTrip($seconds, $zone);
            });
    }

    public function test_instants_around_each_transition_survive_the_round_trip(): void
    {
        $this->limitTo(PropertyRuns::count())->forAll(Generators::elements(...Zones::all()), Generators::choose(-7_200, 7_200))
            ->then(function (string $zone, int $offset): void {
                foreach ((new DateTimeZone($zone))->getTransitions(946_684_800, 1_893_456_000) as $transition) {
                    self::assertRoundTrip($transition['ts'] + $offset, $zone);
                }
            });
    }

    private static function assertRoundTrip(int $seconds, string $zone): void
    {
        $instant = new DateTimeImmutable("@{$seconds}");
        $wallTime = Zones::wallTime($instant, $zone);
        $back = Zones::instant($wallTime, $zone);

        self::assertSame($wallTime, Zones::wallTime($back, $zone), "{$zone} at {$seconds}");
        self::assertLessThanOrEqual($seconds, $back->getTimestamp(), "{$zone} at {$seconds}");
        if ($back->getTimestamp() !== $seconds) {
            // Only a repeated wall time may come back earlier: the original is its later occurrence.
            self::assertLessThanOrEqual(25 * 3_600, $seconds - $back->getTimestamp(), "{$zone} at {$seconds}");
        }
    }
}
