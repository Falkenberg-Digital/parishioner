<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** Why a post was not saved or its status not changed (ADR-0099); a problem of a block comes with the block (BlockRefusal). */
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
    case BlockTooLong = 'block_too_long';
    case RawHtmlNotAllowed = 'raw_html_not_allowed';
    case VideoNotFound = 'video_not_found';
    case MapNotFound = 'map_not_found';
    case GalleryEmpty = 'gallery_empty';
    case ImageMissing = 'image_missing';
    case FileMissing = 'file_missing';
    case FileNotAccepted = 'file_not_accepted';
    case FileTooLarge = 'file_too_large';
    case LabelTooLong = 'label_too_long';
    case UnknownBlock = 'unknown_block';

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
            default => 'blocks',
        };
    }
}
