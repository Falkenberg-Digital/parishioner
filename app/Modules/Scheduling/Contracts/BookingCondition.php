<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use InvalidArgumentException;

/**
 * One node of the condition tree of a booking query (ADR-0077 item 7): all of its parts, any of
 * them, not its part, or the test of one fact against values. "All of nothing" holds for every
 * booking, "any of nothing" for none.
 */
final readonly class BookingCondition
{
    public const string ALL = 'all';

    public const string ANY = 'any';

    public const string NOT = 'not';

    public const string TEST = 'test';

    /**
     * @param  list<self>  $parts
     * @param  list<int|string|bool>  $values
     */
    private function __construct(
        public string $type,
        public array $parts = [],
        public ?BookingFact $fact = null,
        public ?FactTest $test = null,
        public array $values = [],
        public ?int $qualifier = null,
    ) {}

    public static function all(self ...$parts): self
    {
        return new self(self::ALL, array_values($parts));
    }

    public static function any(self ...$parts): self
    {
        return new self(self::ANY, array_values($parts));
    }

    public static function not(self $part): self
    {
        return new self(self::NOT, [$part]);
    }

    /**
     * @param  list<int|string|bool>  $values
     * @param  ?int  $qualifier  the role of BookingFact::RoleHolders
     *
     * @throws InvalidArgumentException when the test does not fit the fact, or takes another number
     *                                  or kind of values
     */
    public static function test(BookingFact $fact, FactTest $test, array $values = [], ?int $qualifier = null): self
    {
        $shape = $fact->shape();
        if (! $test->fits($shape) || ! $test->takes(count($values)) || ($qualifier !== null && $fact !== BookingFact::RoleHolders)) {
            throw new InvalidArgumentException("The test {$test->value} does not fit the fact {$fact->value}.");
        }
        foreach ($values as $value) {
            if (! self::accepts($shape, $value)) {
                throw new InvalidArgumentException("A value does not fit the fact {$fact->value}.");
            }
        }

        return new self(self::TEST, [], $fact, $test, $values, $qualifier);
    }

    private static function accepts(FactShape $shape, int|string|bool $value): bool
    {
        return match ($shape) {
            FactShape::Text => is_string($value) && $value !== '',
            FactShape::Value, FactShape::Set => is_int($value) || (is_string($value) && $value !== ''),
            FactShape::Instant => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) === 1,
            FactShape::Number => is_int($value),
            FactShape::Flag => is_bool($value),
        };
    }
}
