<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Lists\Application\FeedScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The scope of a feed token names one saved list and one format (ADR-0102 item 3). */
#[CoversClass(FeedScope::class)]
#[CoversClass(FeedFormat::class)]
final class FeedScopeTest extends TestCase
{
    /** @return iterable<string, array{FeedFormat}> */
    public static function formats(): iterable
    {
        foreach (FeedFormat::cases() as $format) {
            yield $format->value => [$format];
        }
    }

    #[DataProvider('formats')]
    #[Requirement('INT-CAL-013')]
    #[Requirement('INT-CAL-010')]
    #[Requirement('INT-CAL-003')]
    public function test_the_scope_names_the_list_and_the_format_and_reads_back(FeedFormat $format): void
    {
        self::assertSame("list:12:{$format->value}", FeedScope::of(12, $format));
        self::assertSame([12, $format], FeedScope::read(FeedScope::of(12, $format)));
        self::assertSame('feeds.format.'.$format->value, $format->label());
    }

    /** @return iterable<string, array{string}> */
    public static function foreign(): iterable
    {
        yield 'empty' => [''];
        yield 'an info monitor' => ['list:12'];
        yield 'no list' => ['list::ical_standard'];
        yield 'list zero' => ['list:0:ical_standard'];
        yield 'a leading zero' => ['list:012:ical_standard'];
        yield 'an unknown format' => ['list:12:ical_private'];
        yield 'upper case' => ['list:12:ICAL_STANDARD'];
        yield 'a person' => ['person:12:ical_standard'];
        yield 'a trailing line break' => ["list:12:ical_standard\n"];
    }

    #[DataProvider('foreign')]
    #[Requirement('INT-CAL-013')]
    public function test_a_scope_of_another_shape_names_no_feed(string $scope): void
    {
        self::assertNull(FeedScope::read($scope));
    }

    #[Requirement('INT-CAL-022')]
    #[Requirement('FR-USR-019')]
    public function test_the_public_formats_are_the_short_one_and_both_occupancy_plans(): void
    {
        $values = static fn (array $formats): array => array_values(array_map(static fn (FeedFormat $format): string => $format->value, $formats));

        self::assertSame(['ical_public_short', 'occupancy_plan', 'occupancy_plan_default_time'], $values(array_filter(FeedFormat::cases(), static fn (FeedFormat $format): bool => $format->public())));
        self::assertSame(['occupancy_plan', 'occupancy_plan_default_time'], $values(array_filter(FeedFormat::cases(), static fn (FeedFormat $format): bool => $format->occupancy())));
    }
}
