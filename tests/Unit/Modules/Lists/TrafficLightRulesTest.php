<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\TrafficLight;
use App\Modules\Lists\Contracts\TrafficLightColour;
use App\Modules\Lists\Contracts\TrafficLightCondition;
use App\Modules\Lists\Domain\TrafficLightRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The checks and the evaluation of a traffic light (ADR-0083 items 2 to 4). */
#[CoversClass(TrafficLightRules::class)]
#[CoversClass(TrafficLight::class)]
#[CoversClass(TrafficLightCondition::class)]
final class TrafficLightRulesTest extends TestCase
{
    private const array COLOURS = ['green', 'amber', 'red', 'hidden'];

    /**
     * @param  list<array{int, string, string}>  $conditions
     * @return list<array{fault: string, conditions: list<int>, until: ?int}>
     */
    private static function problems(array $conditions): array
    {
        return TrafficLightRules::problems(
            array_map(static fn (array $condition): array => ['from' => $condition[0], 'colour' => $condition[1], 'label' => $condition[2]], $conditions),
            self::COLOURS,
            5,
            40,
            999_999,
        );
    }

    #[Requirement('FR-LST-067')]
    #[Requirement('FR-LST-068')]
    #[Requirement('FR-LST-069')]
    public function test_a_light_has_one_to_five_conditions_each_with_a_boundary_a_colour_and_a_label(): void
    {
        $five = [[0, 'green', 'None'], [1, 'amber', 'Few'], [4, 'red', 'Many'], [10, 'hidden', 'Too many'], [999_999, 'red', str_repeat('ä', 40)]];
        self::assertSame([], self::problems($five));
        self::assertSame([], self::problems([[0, 'hidden', 'x']]));
        self::assertSame([['fault' => 'no_condition', 'conditions' => [], 'until' => null]], self::problems([]));
        // A sixth condition is refused, and nothing else is said of it.
        self::assertSame([['fault' => 'too_many_conditions', 'conditions' => [], 'until' => null]], self::problems([...$five, [20, 'blue', '']]));

        self::assertSame([['fault' => 'label', 'conditions' => [1], 'until' => null]], self::problems([[0, 'green', 'None'], [1, 'amber', '']]));
        self::assertSame([['fault' => 'label', 'conditions' => [0], 'until' => null]], self::problems([[0, 'green', str_repeat('ä', 41)]]));
        self::assertSame([['fault' => 'colour', 'conditions' => [0], 'until' => null]], self::problems([[0, 'blue', 'None']]));
        self::assertSame([['fault' => 'colour', 'conditions' => [0], 'until' => null]], self::problems([[0, 'Green', 'None']]));
        self::assertSame([['fault' => 'boundary', 'conditions' => [1], 'until' => null]], self::problems([[0, 'green', 'None'], [1_000_000, 'red', 'Many']]));
        self::assertSame(
            [['fault' => 'boundary', 'conditions' => [0], 'until' => null], ['fault' => 'colour', 'conditions' => [0], 'until' => null], ['fault' => 'label', 'conditions' => [0], 'until' => null]],
            array_slice(self::problems([[-1, '', ''], [0, 'green', 'None']]), 0, 3),
        );
    }

    #[Requirement('FR-LST-075')]
    public function test_no_boundary_stands_twice_and_no_hit_count_is_left_without_a_condition(): void
    {
        // The refusal names both conditions with the same boundary.
        self::assertSame([['fault' => 'same_boundary', 'conditions' => [1, 3], 'until' => null]], self::problems([[0, 'green', 'a'], [4, 'amber', 'b'], [2, 'red', 'c'], [4, 'red', 'd']]));
        self::assertSame(
            [['fault' => 'same_boundary', 'conditions' => [0, 1, 2], 'until' => null]],
            self::problems([[0, 'green', 'a'], [0, 'amber', 'b'], [0, 'red', 'c']]),
        );
        // It names the range no condition covers.
        self::assertSame([['fault' => 'uncovered', 'conditions' => [], 'until' => 2]], self::problems([[5, 'red', 'b'], [3, 'amber', 'a']]));
        self::assertSame([['fault' => 'uncovered', 'conditions' => [], 'until' => 0]], self::problems([[1, 'red', 'b']]));
    }

    #[Requirement('FR-LST-075')]
    #[Requirement('FR-LST-073')]
    public function test_the_condition_with_the_highest_boundary_not_above_the_count_applies(): void
    {
        $condition = static fn (int $from, TrafficLightColour $colour): TrafficLightCondition => new TrafficLightCondition($from, $colour, $colour->value);
        $light = new TrafficLight(7, [$condition(0, TrafficLightColour::Green), $condition(1, TrafficLightColour::Amber), $condition(4, TrafficLightColour::Red)], false);

        self::assertSame([0, 1, 1, 1, 2, 2, 2], array_map($light->applying(...), [0, 1, 2, 3, 4, 5, 1_000_000]));
        self::assertSame([0, 3, null], array_map($light->until(...), [0, 1, 2]));
        self::assertSame(0, (new TrafficLight(7, [$condition(0, TrafficLightColour::Hidden)], true))->applying(9));
    }

    public function test_conditions_are_read_trimmed_and_ordered_by_their_boundary(): void
    {
        self::assertSame(
            [['from' => 4, 'colour' => 'red', 'label' => 'Many'], ['from' => 0, 'colour' => 'green', 'label' => 'None']],
            TrafficLightRules::read([['from' => '4', 'colour' => 'red', 'label' => ' Many '], ['from' => 0, 'colour' => 'green', 'label' => 'None', 'more' => 1]]),
        );
        self::assertSame([['from' => 0, 'colour' => 'green', 'label' => '']], TrafficLightRules::read([['from' => 0, 'colour' => 'green']]));
        self::assertSame([], TrafficLightRules::read([]));
        foreach ([['x'], [['colour' => 'green', 'label' => 'a']], [['from' => 'four', 'colour' => 'green', 'label' => 'a']], [['from' => '1234567890', 'colour' => 'green', 'label' => 'a']], [['from' => 1.5, 'colour' => 'green', 'label' => 'a']], [['from' => 1, 'label' => 'a']], [['from' => 1, 'colour' => 3, 'label' => 'a']], [['from' => 1, 'colour' => 'red', 'label' => ['a']]], [['from' => '-1', 'colour' => 'red', 'label' => 'a']]] as $malformed) {
            self::assertNull(TrafficLightRules::read($malformed));
        }
        self::assertSame(
            [0, 2, 9],
            array_column(TrafficLightRules::ordered([['from' => 9, 'colour' => 'red', 'label' => 'c'], ['from' => 0, 'colour' => 'green', 'label' => 'a'], ['from' => 2, 'colour' => 'amber', 'label' => 'b']]), 'from'),
        );
    }
}
