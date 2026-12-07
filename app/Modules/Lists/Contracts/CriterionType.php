<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** The type of an attribute of the criteria catalog; it sets the operators (FR-SRC-002, FR-SRC-003). */
enum CriterionType: string
{
    case Text = 'text';
    case Date = 'date';
    case DateTime = 'datetime';
    case Duration = 'duration';
    case Number = 'number';
    case Enumeration = 'enum';
    case Boolean = 'boolean';
    case Reference = 'reference';
    case ReferenceList = 'reference_list';

    /**
     * The operator set of the type, in the order of the table of FR-SRC-003. Every type but boolean
     * ends with the two operators for an empty value (FR-SRC-020).
     *
     * @return list<Operator>
     */
    public function operators(): array
    {
        $own = match ($this) {
            self::Text => [Operator::Contains, Operator::DoesNotContain, Operator::Equals, Operator::DoesNotEqual, Operator::StartsWith],
            self::Date, self::DateTime => [Operator::On, Operator::Before, Operator::After, Operator::Between],
            self::Duration => [Operator::Equals, Operator::ShorterThan, Operator::LongerThan, Operator::Between],
            self::Number => [Operator::Equals, Operator::GreaterThan, Operator::LessThan, Operator::Between],
            self::Enumeration, self::Reference => [Operator::IsOneOf, Operator::IsNoneOf],
            self::Boolean => [Operator::IsTrue, Operator::IsFalse],
            self::ReferenceList => [Operator::ContainsAnyOf, Operator::ContainsAllOf, Operator::ContainsNoneOf],
        };

        return $this === self::Boolean ? $own : [...$own, Operator::IsEmpty, Operator::IsNotEmpty];
    }
}
