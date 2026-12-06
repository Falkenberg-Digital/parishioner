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
     * @return list<Booking>
     */
    public function apply(array $filter, array $bookings, array $positions): array
    {
        return $filter === [] ? $bookings : array_values(array_filter(
            $bookings,
            fn (Booking $booking): bool => $this->listing->matches($filter, $booking, $positions[$booking->id] ?? 'none'),
        ));
    }
}
