<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The primitive tests of a booking query (ADR-0077 item 7). Texts are compared without regard to
 * case. A test never answers "unknown": a fact without a value fails every test but Empty.
 */
enum FactTest: string
{
    /** The fact equals one of the values; a set holds at least one of them. */
    case Is = 'is';
    case Contains = 'contains';
    case StartsWith = 'starts_with';
    /** A word of the text begins with the value. */
    case WordPrefix = 'word_prefix';
    case Before = 'before';
    case After = 'after';
    /** At or after the value. */
    case From = 'from';
    /** The fact has no value; a set has no member. */
    case IsEmpty = 'empty';

    public function fits(FactShape $shape): bool
    {
        return in_array($this, match ($shape) {
            FactShape::Text => [self::Is, self::Contains, self::StartsWith, self::WordPrefix, self::IsEmpty],
            FactShape::Value, FactShape::Set => [self::Is, self::IsEmpty],
            FactShape::Instant => [self::Before, self::After, self::From, self::IsEmpty],
            FactShape::Number => [self::Is, self::Before, self::After, self::From],
            FactShape::Flag => [self::Is],
        }, true);
    }

    /** Whether the test takes no value, exactly one, or one or more. */
    public function takes(int $values): bool
    {
        return match ($this) {
            self::IsEmpty => $values === 0,
            self::Is => $values >= 1,
            default => $values === 1,
        };
    }
}
