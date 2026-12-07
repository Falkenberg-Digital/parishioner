<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\ColourPalette;
use App\Modules\Lists\Contracts\ColourProblem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The value colours of a tenant (ADR-0088 items 2 and 3). */
#[CoversClass(ColourPalette::class)]
final class ColourPaletteTest extends TestCase
{
    #[Requirement('FR-CAL-011')]
    public function test_without_assignments_the_values_take_the_colours_in_order_and_repeat(): void
    {
        self::assertSame(['event' => 1, 'rental' => 2, 'blocked_period' => 3], ColourPalette::tokens(['event', 'rental', 'blocked_period'], []));
        $ten = array_map(static fn (int $n): string => "v{$n}", range(1, 10));
        self::assertSame([1, 2, 3, 4, 5, 6, 7, 8, 1, 2], array_values(ColourPalette::tokens($ten, [])));
    }

    #[Requirement('FR-CAL-011')]
    public function test_automatic_values_take_the_colours_no_assigned_value_uses(): void
    {
        // The rental keeps 1; the event and the blocked period take the free colours from 2 on.
        self::assertSame(['event' => 2, 'rental' => 1, 'blocked_period' => 3], ColourPalette::tokens(['event', 'rental', 'blocked_period'], ['rental' => 1]));
        // An assignment of a value that no longer exists is ignored.
        self::assertSame(['a' => 1, 'b' => 2], ColourPalette::tokens(['a', 'b'], ['gone' => 1]));
        // Colours excluded for the attribute, such as those of the booking kinds, are skipped.
        self::assertSame(['public_holiday' => 4, 'school_holiday' => 5, 'print_channel' => 6], ColourPalette::tokens(['public_holiday', 'school_holiday', 'print_channel'], [], [1, 2, 3]));
        // With every colour assigned the automatic values take all eight in order.
        $all = ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 6, 'g' => 7, 'h' => 8];
        self::assertSame(1, ColourPalette::tokens([...array_keys($all), 'i'], $all)['i']);
        self::assertSame(['a' => 8, 'b' => 1], ColourPalette::tokens(['a', 'b'], ['a' => 8]));
    }

    #[Requirement('FR-CAL-011')]
    #[Requirement('FR-CAL-009')]
    public function test_two_values_in_one_colour_or_a_forbidden_or_unknown_colour_are_refused(): void
    {
        self::assertNull(ColourPalette::problem(['a' => 1, 'b' => 2]));
        self::assertNull(ColourPalette::problem([]));
        self::assertSame(ColourProblem::SameColour, ColourPalette::problem(['a' => 3, 'b' => 3]));
        self::assertSame(ColourProblem::Unknown, ColourPalette::problem(['a' => 0]));
        self::assertSame(ColourProblem::Unknown, ColourPalette::problem(['a' => 9]));
        self::assertSame(ColourProblem::BookingKind, ColourPalette::problem(['public_holiday' => 2], [1, 2, 3]));
    }
}
