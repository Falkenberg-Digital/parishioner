<?php

declare(strict_types=1);

namespace Tests\Gates;

use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;
use Tooling\Colour;

#[CoversClass(Colour::class)]
#[Requirement('NFR-A11Y-009')]
final class ColourTest extends TestCase
{
    use TestTrait;

    /** @return iterable<string, array{string, array{int, int, int}}> */
    public static function knownColours(): iterable
    {
        // Reference values from the CSS Color 4 conversion, rounded to 8 bits.
        yield 'white' => ['oklch(1 0 0)', [255, 255, 255]];
        yield 'black' => ['oklch(0 0 0)', [0, 0, 0]];
        yield 'neutral grey' => ['oklch(0.5 0 0)', [99, 99, 99]];
        yield 'percentage lightness' => ['oklch(50% 0 0)', [99, 99, 99]];
        yield 'blue of the original logo' => ['oklch(0.538 0.143 260.6)', [58, 107, 192]];
        yield 'with alpha and degrees' => ['oklch(0.538 0.143 260.6deg / 50%)', [58, 107, 192]];
        yield 'out of gamut is clipped' => ['oklch(0.7 0.4 30)', [255, 0, 0]];
        yield 'hex' => ['#3A6BC0', [58, 107, 192]];
    }

    /** @param array{int, int, int} $rgb */
    #[DataProvider('knownColours')]
    public function test_it_converts_token_values_to_srgb(string $value, array $rgb): void
    {
        $parsed = Colour::parse($value);

        foreach ($rgb as $i => $channel) {
            self::assertEqualsWithDelta($channel, $parsed[$i], 1, "channel {$i} of {$value}");
        }
    }

    public function test_it_refuses_a_value_it_cannot_read(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("'rgb(1, 2, 3)' is neither");

        Colour::parse('rgb(1, 2, 3)');
    }

    public function test_black_on_white_is_21_to_1_and_a_colour_on_itself_is_1_to_1(): void
    {
        self::assertEqualsWithDelta(21.0, Colour::contrast([0, 0, 0], [255, 255, 255]), 0.001);
        self::assertEqualsWithDelta(1.0, Colour::contrast([58, 107, 192], [58, 107, 192]), 0.001);
        // WCAG's own example: #767676 on white is just above 4.5:1.
        self::assertEqualsWithDelta(4.54, Colour::contrast(Colour::parse('#767676'), [255, 255, 255]), 0.01);
    }

    public function test_hex_writes_two_lower_case_digits_per_channel(): void
    {
        self::assertSame('#0a6bff', Colour::hex([10, 107, 255]));
    }

    public function test_contrast_is_symmetric_and_between_1_and_21(): void
    {
        $channel = Generators::choose(0, 255);

        $this->limitTo(PropertyRuns::count())->forAll($channel, $channel, $channel, $channel, $channel, $channel)
            ->then(function (int $r1, int $g1, int $b1, int $r2, int $g2, int $b2): void {
                $ratio = Colour::contrast([$r1, $g1, $b1], [$r2, $g2, $b2]);

                self::assertEqualsWithDelta($ratio, Colour::contrast([$r2, $g2, $b2], [$r1, $g1, $b1]), 1e-9);
                self::assertGreaterThanOrEqual(1.0, $ratio);
                self::assertLessThanOrEqual(21.0 + 1e-9, $ratio);
            });
    }

    public function test_hex_and_parse_round_trip(): void
    {
        $channel = Generators::choose(0, 255);

        $this->limitTo(PropertyRuns::count())->forAll($channel, $channel, $channel)
            ->then(function (int $r, int $g, int $b): void {
                self::assertSame([$r, $g, $b], Colour::parse(Colour::hex([$r, $g, $b])));
            });
    }

    public function test_lighter_greys_have_more_luminance(): void
    {
        $lightness = Generators::choose(0, 99);

        $this->limitTo(PropertyRuns::count())->forAll($lightness)
            ->then(function (int $l): void {
                $darker = Colour::parse(sprintf('oklch(%.2f 0 0)', $l / 100));
                $lighter = Colour::parse(sprintf('oklch(%.2f 0 0)', ($l + 1) / 100));

                self::assertGreaterThanOrEqual(Colour::luminance($darker), Colour::luminance($lighter));
            });
    }
}
