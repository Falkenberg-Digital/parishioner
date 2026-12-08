<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

/**
 * The home page of the tenant from its published posts (FR-PUB-028 to FR-PUB-032, ADR-0099 item 7).
 * The pinned posts, by position and then newest start first, each take the first free slot at or
 * after their position; the free slots then take the posts without a position, newest start first.
 * A post that finds no slot is on the overview, newest start first.
 */
final class HomeArrangement
{
    /**
     * @param  list<array{id: int, position: ?int, start: int}>  $posts  the published posts; `start` orders them
     * @return array{slots: array<int, int>, overview: list<int>} the post of each filled slot by slot number, and the rest
     */
    public static function arrange(array $posts, int $count): array
    {
        $newestFirst = static fn (array $a, array $b): int => [$b['start'], $b['id']] <=> [$a['start'], $a['id']];
        $pinned = array_values(array_filter($posts, static fn (array $post): bool => $post['position'] !== null));
        $free = array_values(array_filter($posts, static fn (array $post): bool => $post['position'] === null));
        usort($pinned, static fn (array $a, array $b): int => $a['position'] === $b['position'] ? $newestFirst($a, $b) : $a['position'] <=> $b['position']);
        usort($free, $newestFirst);

        $slots = [];
        $left = [];
        foreach ($pinned as $post) {
            $slot = max(1, $post['position']);
            while (isset($slots[$slot])) {
                $slot++;
            }
            if ($slot <= $count) {
                $slots[$slot] = $post['id'];
            } else {
                $left[] = $post;
            }
        }
        for ($slot = 1; $slot <= $count && $free !== []; $slot++) {
            if (! isset($slots[$slot])) {
                $slots[$slot] = array_shift($free)['id'];
            }
        }
        ksort($slots);
        $left = [...$left, ...$free];
        usort($left, $newestFirst);

        return ['slots' => $slots, 'overview' => array_column($left, 'id')];
    }
}
