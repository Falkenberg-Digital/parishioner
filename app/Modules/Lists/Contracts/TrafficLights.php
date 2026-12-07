<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The traffic lights of the accounts on the saved lists (FR-LST-066 to FR-LST-075, ADR-0083). A
 * light belongs to one account and one list and is answered to that account only.
 */
interface TrafficLights
{
    public const int MAX_CONDITIONS = 5;

    public const int MAX_LIGHTS = 20;

    public const int LABEL_LENGTH = 40;

    public const int MAX_BOUNDARY = 999_999;

    /** The reader's light on a list, or null without one; it is answered for a list the reader may no longer see too. */
    public function of(ListReader $reader, int $list): ?TrafficLight;

    /** @return list<TrafficLight> every light of the reader, also on lists they may no longer see, by the list */
    public function all(ListReader $reader): array;

    /**
     * Keeps the reader's light on a list they may see, in place of the one they had.
     *
     * @param  array<array-key, mixed>  $conditions  each a boundary `from`, a `colour` and a `label`
     * @return ?list<TrafficLightProblem> null when it was kept; an empty list when the reader may not see the list
     */
    public function keep(ListReader $reader, int $list, array $conditions, bool $hideAtZero): ?array;

    /** Removes the reader's light on a list, also on one they may no longer see. */
    public function remove(ListReader $reader, int $list): void;
}
