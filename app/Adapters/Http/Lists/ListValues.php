<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\Criterion;
use Collator;

/**
 * The values an attribute chooses from, in the order bookings are ordered by them (ADR-0080
 * item 3): a fixed set as the platform declares it, records by their names as the reader sees them.
 */
final readonly class ListValues
{
    public function __construct(private SearchChoices $choices) {}

    /**
     * @return array<int|string, string> the label of each value, in order; none for an attribute that takes typed values
     */
    public function ordered(Criterion $entry): array
    {
        $set = SearchChoices::set($entry);
        $labels = [];
        foreach ($set === null ? [] : $this->choices->of([$entry])[$set] ?? [] as $choice) {
            // Of the records, only those a booking can name: "me" is a way to ask, not a value.
            if ($entry->values !== null || is_int($choice['value'])) {
                $labels[$choice['value']] = $choice['label'];
            }
        }
        if ($entry->values === null) {
            $collator = new Collator(app()->getLocale());
            uasort($labels, static fn (string $one, string $other): int => (int) $collator->compare($one, $other));
        }

        return $labels;
    }
}
