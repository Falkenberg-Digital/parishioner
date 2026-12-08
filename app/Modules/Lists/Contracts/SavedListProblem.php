<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** Why a change to a saved list is refused (ADR-0079 items 1, 3 and 5). */
enum SavedListProblem: string
{
    case InvalidName = 'invalid_name';
    case NameTaken = 'name_taken';
    case InvalidDescription = 'invalid_description';
    case UnknownGroup = 'unknown_group';
    /** The print channel to file the list under is not an active one (ADR-0098 item 7). */
    case UnknownPrintChannel = 'unknown_print_channel';
    /** The definition has problems; the refusal carries them. */
    case Definition = 'definition';
    /** A built-in list keeps what it ships with and is never deleted. */
    case BuiltIn = 'built_in';
    /** The reader may not change this list, or not in this way. */
    case NotAllowed = 'not_allowed';
    /** The list does not exist, or not for this reader. */
    case NotAvailable = 'not_available';

    /** The translation key of the refusal. */
    public function message(): string
    {
        return 'lists.problem.'.$this->value;
    }
}
