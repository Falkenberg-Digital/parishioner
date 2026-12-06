<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** Why a change of a parish or a region is refused (FR-ADM-003, ADR-0039); each names its interface text. */
enum ParishProblem: string
{
    case InvalidName = 'invalid_name';
    case InvalidShortCode = 'invalid_short_code';
    case ShortCodeTaken = 'short_code_taken';
    case RegionNameTaken = 'region_name_taken';
    case UnknownRegion = 'unknown_region';
    case LastActiveParish = 'last_active_parish';

    public function message(): string
    {
        return 'admin.parishes.problem.'.$this->value;
    }
}
