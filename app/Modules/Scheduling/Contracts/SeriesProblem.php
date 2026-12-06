<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why a series rule or its date list is refused (FR-SER-006, FR-SER-009, ADR-0058). */
enum SeriesProblem: string
{
    case NotEvent = 'not_event';
    case InSeries = 'in_series';
    case NoParish = 'no_parish';
    case NotPermitted = 'not_permitted';
    case Interval = 'interval';
    case LastDate = 'last_date';
    case TooFar = 'too_far';
    case TooMany = 'too_many';
    case NoDates = 'no_dates';
    case InvalidDate = 'invalid_date';
    case DuplicateDate = 'duplicate_date';
    case DateTaken = 'date_taken';

    /** The field the refusal is shown on. */
    public function field(): string
    {
        return match ($this) {
            self::Interval => 'interval',
            self::LastDate, self::TooFar => 'last',
            self::TooMany, self::NoDates, self::InvalidDate, self::DuplicateDate, self::DateTaken => 'dates',
            self::NotEvent, self::InSeries, self::NoParish, self::NotPermitted => 'series',
        };
    }

    public function message(): string
    {
        return 'series.problem.'.$this->value;
    }
}
