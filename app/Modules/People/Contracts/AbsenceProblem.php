<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** Why an absence was refused (FR-ABS-008, FR-ABS-019, FR-ABS-022, FR-ABS-023, ADR-0093 item 4). */
enum AbsenceProblem: string
{
    case NotAllowed = 'not_allowed';
    case NotMember = 'not_member';
    case UnknownGroup = 'unknown_group';
    case UnknownType = 'unknown_type';
    case InactiveType = 'inactive_type';
    case NoRange = 'no_range';
    case TooManyRanges = 'too_many_ranges';
    case InvalidDay = 'invalid_day';
    case EndsBeforeStart = 'ends_before_start';
    case RangesOverlap = 'ranges_overlap';
    case Duplicate = 'duplicate';

    /** The translation key of the message. */
    public function message(): string
    {
        return 'absences.problem.'.$this->value;
    }
}
