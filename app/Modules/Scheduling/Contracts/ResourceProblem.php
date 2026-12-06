<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why a change of the resource catalog is refused (ADR-0047); each names its interface text and its field. */
enum ResourceProblem: string
{
    case InvalidName = 'invalid_name';
    case InvalidSite = 'invalid_site';
    case InvalidColour = 'invalid_colour';
    case UnknownParish = 'unknown_parish';
    case InactiveParish = 'inactive_parish';
    case UnknownBuilding = 'unknown_building';
    case UnknownGroup = 'unknown_group';
    case UnknownRoom = 'unknown_room';
    case OtherParish = 'other_parish';
    case InvalidShortCode = 'invalid_short_code';
    case ShortCodeTaken = 'short_code_taken';
    case InvalidBuffer = 'invalid_buffer';
    case InvalidReason = 'invalid_reason';
    case SameRoom = 'same_room';
    case CouplingExists = 'coupling_exists';
    case EquipmentGroupFixed = 'equipment_group_fixed';

    public function message(): string
    {
        return 'resources.problem.'.$this->value;
    }

    /** The form field the problem belongs to. */
    public function field(): string
    {
        return match ($this) {
            self::InvalidSite => 'site',
            self::InvalidColour => 'colour',
            self::UnknownParish, self::InactiveParish => 'parish',
            self::UnknownBuilding, self::OtherParish => 'building',
            self::UnknownGroup => 'group',
            self::UnknownRoom => 'room',
            self::InvalidShortCode, self::ShortCodeTaken => 'short_code',
            self::InvalidBuffer => 'buffer_before',
            self::InvalidReason => 'reason',
            self::SameRoom, self::CouplingExists => 'blocked',
            self::InvalidName, self::EquipmentGroupFixed => 'name',
        };
    }
}
