<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** Why a person record is refused (FR-DIR-001, FR-DIR-002, FR-DIR-007, ADR-0092 item 1). */
enum PersonProblem: string
{
    case InvalidName = 'invalid_name';
    case InvalidAbbreviation = 'invalid_abbreviation';
    case AbbreviationTaken = 'abbreviation_taken';
    case InvalidColour = 'invalid_colour';
    case InvalidText = 'invalid_text';
    case InvalidPhone = 'invalid_phone';
    case InvalidEmail = 'invalid_email';
    case TooManyEmails = 'too_many_emails';
    case UnknownGroup = 'unknown_group';

    /** The interface text that explains the problem. */
    public function message(): string
    {
        return 'directory.problem.'.$this->value;
    }
}
