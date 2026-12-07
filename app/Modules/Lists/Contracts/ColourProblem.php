<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** Why the colours of an attribute were refused (ADR-0088 item 3). */
enum ColourProblem: string
{
    /** Two values of the attribute were given the same colour. */
    case SameColour = 'same_colour';

    /** A kind of calendar day entry was given a colour that a booking kind shows. */
    case BookingKind = 'booking_kind';

    /** A booking kind was given a colour that a kind of calendar day entry was assigned. */
    case CalendarDay = 'calendar_day';

    /** A colour that is not one of the eight value colours. */
    case Unknown = 'unknown';
}
