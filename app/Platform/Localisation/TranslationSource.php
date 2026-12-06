<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/** Who made a translation of user-entered text (ADR-0060 item 3). */
enum TranslationSource: string
{
    case Person = 'person';
    case Machine = 'machine';
}
