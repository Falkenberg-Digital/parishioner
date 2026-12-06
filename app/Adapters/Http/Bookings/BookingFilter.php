<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingListing;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The filter of the booking list as the query of its address (ADR-0064 item 5): reads it, refuses
 * what the list does not know, and hands the rule of the applicable kinds to the Scheduling module.
 *
 * @phpstan-type Criterion array{name: string, kinds: list<string>, options: list<array{value: string, label: string}>}
 */
final readonly class BookingFilter
{
    /** The parameter of the address that names the colour rule. */
    public const string COLOUR = 'colour';

    public function __construct(private BookingListing $listing) {}

    /** @return list<string> the criteria, in the order they are offered */
    public function names(): array
    {
        return $this->listing->criteria();
    }

    /** @return list<string> the booking kinds a criterion applies to */
    public function kinds(string $criterion): array
    {
        return $this->listing->appliesTo($criterion);
    }

    /**
     * The filter the address asks for; an unknown parameter or value is invalid input.
     *
     * @param  array<array-key, mixed>  $query
     * @param  list<Criterion>  $criteria
     * @param  list<string>  $other  the parameters of the address that are no criteria
     * @return array<string, list<string>>
     */
    public function read(array $query, array $criteria, array $other = []): array
    {
        $offered = [];
        foreach ($criteria as $criterion) {
            $offered[$criterion['name']] = array_column($criterion['options'], 'value');
        }
        if (array_diff(array_map(strval(...), array_keys($query)), array_keys($offered), $other) !== []) {
            throw new BadRequestHttpException;
        }
        $filter = $this->listing->filter($query);
        foreach ($filter as $name => $values) {
            if (array_diff($values, $offered[$name] ?? []) !== []) {
                throw new BadRequestHttpException;
            }
        }

        return $filter;
    }

    /** @return list<string> the colour rules on offer (FR-SER-016) */
    public function colourRules(): array
    {
        return $this->listing->colourRules();
    }

    /**
     * The colour rule the address asks for, or null; an unknown rule is invalid input
     * (ADR-0070 item 1).
     *
     * @param  array<array-key, mixed>  $query
     */
    public function colour(array $query): ?string
    {
        $rule = $query[self::COLOUR] ?? null;
        if ($rule === null) {
            return null;
        }

        return is_string($rule) && in_array($rule, $this->listing->colourRules(), true) ? $rule : throw new BadRequestHttpException;
    }

    /**
     * @param  list<Booking>  $bookings
     * @param  array<int, string>  $positions
     * @return array<int, array{colour: int, stands: string, number: ?int}>
     */
    public function marks(?string $rule, array $bookings, array $positions): array
    {
        return $rule === null ? [] : $this->listing->marks($rule, $bookings, $positions);
    }

    /**
     * The criterion a filter is refused for, with the kinds it applies to (ADR-0064 item 3).
     *
     * @param  array<string, list<string>>  $filter
     * @return array{criterion: string, kinds: list<string>}|null
     */
    public function refusal(array $filter): ?array
    {
        $criterion = $this->listing->refused($filter);

        return $criterion === null ? null : ['criterion' => $criterion, 'kinds' => $this->kinds($criterion)];
    }

    /**
     * @param  array<string, list<string>>  $filter
     * @param  list<Booking>  $bookings
     * @param  array<int, string>  $positions  the series position of the occurrences
     * @param  array<int, array{rooms: list<string>, equipment: list<string>}>  $conflicts  the conflict states by booking
     * @return list<Booking>
     */
    public function apply(array $filter, array $bookings, array $positions, array $conflicts = []): array
    {
        return $filter === [] ? $bookings : array_values(array_filter(
            $bookings,
            fn (Booking $booking): bool => $this->listing->matches($filter, $booking, $positions[$booking->id] ?? 'none', $conflicts[$booking->id] ?? []),
        ));
    }
}
