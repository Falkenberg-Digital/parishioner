<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * How a criterion compares the value of its attribute (FR-SRC-003, ADR-0076 item 3). The value of a
 * case is the name stored in a definition and written in an address.
 */
enum Operator: string
{
    case Contains = 'contains';
    case DoesNotContain = 'does_not_contain';
    case Equals = 'equals';
    case DoesNotEqual = 'does_not_equal';
    case StartsWith = 'starts_with';
    case On = 'on';
    case Before = 'before';
    case After = 'after';
    case Between = 'between';
    case ShorterThan = 'shorter_than';
    case LongerThan = 'longer_than';
    case GreaterThan = 'greater_than';
    case LessThan = 'less_than';
    case IsOneOf = 'is_one_of';
    case IsNoneOf = 'is_none_of';
    case IsTrue = 'is_true';
    case IsFalse = 'is_false';
    case ContainsAnyOf = 'contains_any_of';
    case ContainsAllOf = 'contains_all_of';
    case ContainsNoneOf = 'contains_none_of';
    case IsEmpty = 'is_empty';
    case IsNotEmpty = 'is_not_empty';
}
