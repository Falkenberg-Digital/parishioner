<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Every refusal of one save, by field (FR-EVT-029 criterion 2), and, for a hard conflict, the
 * resources and bookings it concerns (FR-BKG-014, ADR-0054), and the warnings a save must confirm
 * first (ADR-0055 item 5), and the resembling bookings it must confirm (ADR-0065).
 */
final readonly class BookingProblems
{
    /**
     * @param  non-empty-array<string, BookingProblem>  $fields
     * @param  list<HardConflict>  $conflicts
     * @param  list<Obstacle>  $warnings  soft conflicts and tight turnarounds not yet confirmed (FR-EVT-031)
     * @param  list<int>  $duplicates  resembling bookings not yet confirmed (FR-EVT-030, ADR-0065)
     */
    public function __construct(public array $fields, public array $conflicts = [], public array $warnings = [], public array $duplicates = []) {}

    /** Whether the save only waits for a confirmation, so that sending it again with `confirmations()` goes through. */
    public function confirmable(): bool
    {
        return array_diff(array_keys($this->fields), ['warnings', 'duplicates']) === [];
    }

    /**
     * The keys that confirm every warning and resembling booking of this refusal.
     *
     * @return list<string>
     */
    public function confirmations(): array
    {
        return [
            ...array_map(static fn (Obstacle $warning): string => $warning->key(), $this->warnings),
            ...array_map(static fn (int $booking): string => "duplicate:{$booking}", $this->duplicates),
        ];
    }
}
