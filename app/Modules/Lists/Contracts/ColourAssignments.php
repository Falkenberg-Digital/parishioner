<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The value colours an administrator assigned to the values of an attribute (ADR-0088 item 1): a
 * colour-rule attribute, `booking_kind` or `calendar_day`. A value without an assignment is
 * automatic and takes its colour from ColourPalette::tokens().
 */
interface ColourAssignments
{
    /** @return array<int|string, int> the assigned colour (1 to 8) by value */
    public function of(string $attribute): array;

    /**
     * Replaces the assignments of an attribute; a value left out becomes automatic.
     *
     * @param  array<int|string, int>  $tokens
     * @param  list<int>  $forbidden  colours the attribute may not take
     */
    public function assign(string $attribute, array $tokens, array $forbidden = []): ?ColourProblem;
}
