<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why an upload or a change of a document is refused (NFR-SEC-029 to NFR-SEC-031, ADR-0053). */
enum UploadProblem: string
{
    case TypeNotAllowed = 'type_not_allowed';
    case TooLarge = 'too_large';
    case QuotaReached = 'quota_reached';
    case ActiveContent = 'active_content';
    case Unreadable = 'unreadable';
    case LabelTooLong = 'label_too_long';
    case NotPermitted = 'not_permitted';

    public function message(): string
    {
        return 'documents.problem.'.$this->value;
    }
}
