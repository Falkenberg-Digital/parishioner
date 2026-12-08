<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** What a calendar day entry marks: a holiday (ADR-0067 item 1) or a date of a print channel (ADR-0098 item 5). */
#[CatalogEnumeration('Calendar day entry kind')]
enum CalendarDayKind: string
{
    case PublicHoliday = 'public_holiday';
    case SchoolHoliday = 'school_holiday';
    case PrintSubmissionDeadline = 'print_submission_deadline';
    case PrintIssueDate = 'print_issue_date';
    case PrintValidityDate = 'print_validity_date';

    /** @return list<self> the kinds a series can skip */
    public static function holidays(): array
    {
        return [self::PublicHoliday, self::SchoolHoliday];
    }

    /** @return list<self> the kinds of a print channel date, which name their print channel */
    public static function printDates(): array
    {
        return [self::PrintSubmissionDeadline, self::PrintIssueDate, self::PrintValidityDate];
    }

    public function isPrintDate(): bool
    {
        return in_array($this, self::printDates(), true);
    }
}
