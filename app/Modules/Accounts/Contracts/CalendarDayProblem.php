<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** Why a change of a calendar day entry is refused (FR-ADM-025, ADR-0067 item 2); each names its interface text. */
enum CalendarDayProblem: string
{
    case InvalidKind = 'invalid_kind';
    case InvalidDate = 'invalid_date';
    case EndBeforeStart = 'end_before_start';
    case TooManyDays = 'too_many_days';
    case InvalidLabel = 'invalid_label';
    case InvalidColour = 'invalid_colour';
    case UnknownParish = 'unknown_parish';
    /** A print channel date without its channel or with a parish, or a holiday with a channel (ADR-0098 item 5). */
    case InvalidChannel = 'invalid_channel';

    public function message(): string
    {
        return 'admin.holidays.problem.'.$this->value;
    }

    /** The field of the form the problem belongs to. */
    public function field(): string
    {
        return match ($this) {
            self::InvalidKind => 'kind',
            self::InvalidDate => 'from',
            self::EndBeforeStart, self::TooManyDays => 'until',
            self::InvalidLabel => 'label',
            self::InvalidColour => 'colour',
            self::UnknownParish => 'parish',
            self::InvalidChannel => 'channel',
        };
    }
}
