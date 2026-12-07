<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** Why a list definition, or one of its rows, is refused (ADR-0077 item 5, ADR-0080 items 1 to 3). */
enum DefinitionFault: string
{
    case NoKind = 'no_kind';
    case UnknownKind = 'unknown_kind';
    case TooManyRows = 'too_many_rows';
    case UnknownAttribute = 'unknown_attribute';
    case UnknownLinkage = 'unknown_linkage';
    /** The attribute does not take the operator, or the tenant does not offer it. */
    case Operator = 'operator';
    case ValueCount = 'value_count';
    case Value = 'value';
    /** A range starts after it ends. */
    case Range = 'range';
    case Role = 'role';
    /** The attribute is not offered for every booking kind of the definition. */
    case NotApplicable = 'not_applicable';
    case NoColumn = 'no_column';
    case TooManyColumns = 'too_many_columns';
    /** A column names an attribute that has no value to show, or that the tenant does not offer. */
    case UnknownColumn = 'unknown_column';
    case ColumnLabel = 'column_label';
    case ColumnWidth = 'column_width';
    case NoSort = 'no_sort';
    case TooManySorts = 'too_many_sorts';
    /** A sort criterion names an attribute bookings cannot be ordered by, or names one twice. */
    case UnknownSort = 'unknown_sort';
    case UnknownColour = 'unknown_colour';
}
