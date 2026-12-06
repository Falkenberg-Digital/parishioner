<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/** Why a translation of user-entered text was not saved (ADR-0060). */
enum TranslationProblem: string
{
    case UnknownField = 'unknown_field';
    case NotEnabled = 'not_enabled';
    case TooLong = 'too_long';
    case MadeByPerson = 'made_by_person';

    public function message(): string
    {
        return 'translations.problem.'.$this->value;
    }
}
