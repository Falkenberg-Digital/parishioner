<?php

declare(strict_types=1);

namespace Tests\Property\Modules\Scheduling;

use App\Modules\Scheduling\Domain\Conflicts;
use DateTimeImmutable;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The buffer rule over random spans (ADR-0055 item 1, plan P2 step 4): in a zone without daylight
 * saving, two bookings are a tight turnaround exactly when they do not overlap and the gap between
 * them is shorter than the larger of the room's days before and after; the answer does not depend on
 * which booking is asked about.
 */
#[CoversClass(Conflicts::class)]
final class BufferRulePropertyTest extends TestCase
{
    use TestTrait;

    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-BKG-011')]
    #[Requirement('FR-BKG-012')]
    public function test_a_tight_turnaround_is_a_gap_shorter_than_the_buffer_in_either_order(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(
                Generators::choose(0, 20_000),
                Generators::choose(1, 3_000),
                Generators::choose(0, 20_000),
                Generators::choose(1, 3_000),
                Generators::choose(0, 5),
                Generators::choose(0, 5),
            )
            ->then(static function (int $aStart, int $aLength, int $bStart, int $bLength, int $before, int $after): void {
                $base = new DateTimeImmutable('2026-12-01 00:00Z');
                $at = static fn (int $minutes): DateTimeImmutable => $base->modify("+{$minutes} minutes");
                [$aFrom, $aUntil, $bFrom, $bUntil] = [$at($aStart), $at($aStart + $aLength), $at($bStart), $at($bStart + $bLength)];
                $overlap = $aStart < $bStart + $bLength && $bStart < $aStart + $aLength;
                $gap = max($bStart - ($aStart + $aLength), $aStart - ($bStart + $bLength));

                $tight = Conflicts::tight($aFrom, $aUntil, $bFrom, $bUntil, $before, $after, 'UTC');

                self::assertSame(! $overlap && $gap < max($before, $after) * 1440, $tight);
                self::assertSame($tight, Conflicts::tight($bFrom, $bUntil, $aFrom, $aUntil, $before, $after, 'UTC'));
            });
    }
}
