<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Domain\HomeArrangement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The home page arranged from the published posts and the slot count (FR-PUB-028 to FR-PUB-032, ADR-0099 item 7). */
#[CoversClass(HomeArrangement::class)]
final class HomeArrangementTest extends TestCase
{
    /** @return array{id: int, position: ?int, start: int} */
    private static function post(int $id, int $start, ?int $position = null): array
    {
        return ['id' => $id, 'position' => $position, 'start' => $start];
    }

    #[Requirement('FR-PUB-030')]
    public function test_without_pinned_posts_the_slots_take_the_newest_first_and_the_rest_go_to_the_overview(): void
    {
        $arranged = HomeArrangement::arrange([self::post(1, 100), self::post(2, 300), self::post(3, 200), self::post(4, 50)], 3);

        self::assertSame([1 => 2, 2 => 3, 3 => 1], $arranged['slots']);
        self::assertSame([4], $arranged['overview']);
    }

    #[Requirement('FR-PUB-028')]
    #[Requirement('FR-PUB-031')]
    public function test_posts_sharing_a_position_are_newest_first_and_push_the_next_pinned_post_back(): void
    {
        $arranged = HomeArrangement::arrange([self::post(1, 100, 1), self::post(2, 200, 1), self::post(3, 300, 2), self::post(4, 400)], 4);

        self::assertSame([1 => 2, 2 => 1, 3 => 3, 4 => 4], $arranged['slots']);
        self::assertSame([], $arranged['overview']);
    }

    #[Requirement('FR-PUB-028')]
    #[Requirement('FR-PUB-030')]
    public function test_a_pinned_post_keeps_its_slot_and_the_others_fill_around_it(): void
    {
        $arranged = HomeArrangement::arrange([self::post(1, 100, 2), self::post(2, 500), self::post(3, 400), self::post(4, 300)], 3);

        self::assertSame([1 => 2, 2 => 1, 3 => 3], $arranged['slots']);
        self::assertSame([4], $arranged['overview']);
    }

    #[Requirement('FR-PUB-032')]
    public function test_a_pinned_post_pushed_past_the_last_slot_goes_to_the_overview_newest_first(): void
    {
        $arranged = HomeArrangement::arrange([self::post(1, 100, 2), self::post(2, 200, 2), self::post(3, 50), self::post(4, 900)], 2);

        self::assertSame([1 => 4, 2 => 2], $arranged['slots']);
        self::assertSame([1, 3], $arranged['overview']);
    }

    #[Requirement('FR-PUB-031')]
    public function test_no_slot_holds_more_than_one_post_and_every_post_is_placed_once(): void
    {
        $posts = [];
        for ($id = 1; $id <= 40; $id++) {
            $posts[] = self::post($id, ($id * 37) % 23, $id % 3 === 0 ? ($id % 7) + 1 : null);
        }
        foreach ([1, 5, 12, 24] as $count) {
            $arranged = HomeArrangement::arrange($posts, $count);
            $placed = [...array_values($arranged['slots']), ...$arranged['overview']];
            sort($placed);
            self::assertSame(range(1, 40), $placed);
            self::assertLessThanOrEqual($count, count($arranged['slots']));
            foreach (array_keys($arranged['slots']) as $slot) {
                self::assertGreaterThanOrEqual(1, $slot);
                self::assertLessThanOrEqual($count, $slot);
            }
        }
    }

    #[Requirement('FR-PUB-032')]
    public function test_the_overview_mixes_pinned_and_other_posts_newest_first(): void
    {
        $arranged = HomeArrangement::arrange([self::post(1, 100, 1), self::post(2, 200, 1), self::post(3, 900), self::post(4, 50)], 1);

        self::assertSame([1 => 2], $arranged['slots']);
        self::assertSame([3, 1, 4], $arranged['overview']);
    }

    #[Requirement('FR-PUB-028')]
    public function test_a_position_below_the_first_slot_counts_as_the_first(): void
    {
        $arranged = HomeArrangement::arrange([self::post(1, 100), self::post(2, 50, 0)], 2);

        self::assertSame([1 => 2, 2 => 1], $arranged['slots']);
    }
}
