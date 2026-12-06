<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** What a calendar day entry marks; only the two holiday kinds are maintained so far (ADR-0067 item 1). */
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
}
