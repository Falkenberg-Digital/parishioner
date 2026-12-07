<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** Why a change to an entry of the criteria catalog is refused (ADR-0076 item 4). */
enum CriteriaProblem: string
{
    case NoOperator = 'no_operator';
    case UnknownOperator = 'unknown_operator';
    case NoKind = 'no_kind';
    case UnknownKind = 'unknown_kind';

    /** The field of the form the refusal concerns. */
    public function field(): string
    {
        return match ($this) {
            self::NoOperator, self::UnknownOperator => 'operators',
            self::NoKind, self::UnknownKind => 'kinds',
        };
    }

    /** The translation key of the refusal. */
    public function message(): string
    {
        return 'criteria.problem.'.$this->value;
    }
}
