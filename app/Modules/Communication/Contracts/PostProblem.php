<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** Why a post was not saved or its status not changed (ADR-0099). */
enum PostProblem: string
{
    case TitleMissing = 'title_missing';
    case TitleTooLong = 'title_too_long';
    case LeadMissing = 'lead_missing';
    case LeadTooLong = 'lead_too_long';
    case AuthorTooLong = 'author_too_long';
    case CreditMissing = 'credit_missing';
    case CreditTooLong = 'credit_too_long';
    case ImageNotAccepted = 'image_not_accepted';
    case ImageTooLarge = 'image_too_large';
    case EndBeforeStart = 'end_before_start';
    case PositionAboveSlots = 'position_above_slots';
    case UnknownArea = 'unknown_area';
    case InactiveArea = 'inactive_area';
    case PeriodEnded = 'period_ended';
    case NotFound = 'not_found';

    /** The field of the post form the problem belongs to. */
    public function field(): string
    {
        return match ($this) {
            self::TitleMissing, self::TitleTooLong, self::NotFound => 'title',
            self::LeadMissing, self::LeadTooLong => 'lead',
            self::AuthorTooLong => 'author',
            self::CreditMissing, self::CreditTooLong => 'image_credit',
            self::ImageNotAccepted, self::ImageTooLarge => 'image',
            self::EndBeforeStart => 'end_date',
            self::PositionAboveSlots => 'fixed_position',
            self::UnknownArea, self::InactiveArea => 'areas',
            self::PeriodEnded => 'status',
        };
    }
}
