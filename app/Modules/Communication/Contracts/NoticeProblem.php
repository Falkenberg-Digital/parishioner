<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** Why a setting of notices was refused (FR-NTF-011 criterion 3, FR-NTF-017, ADR-0096 items 6, 8 and 11). */
enum NoticeProblem: string
{
    case InvalidEmail = 'invalid_email';
    case InvalidTime = 'invalid_time';
    case InvalidAge = 'invalid_age';

    /** The translation key of the message. */
    public function message(): string
    {
        return 'notices.problem.'.$this->value;
    }
}
