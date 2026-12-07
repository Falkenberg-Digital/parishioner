<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Modules\Lists\Contracts\ListDefinition;

/**
 * The list a calendar view shows (ADR-0085 item 5): its definition, the value the address takes for
 * it, its name and why it was taken. A list the reader may not see has no definition.
 */
final readonly class CalendarList
{
    /** The address named the list. */
    public const string CHOSEN = 'chosen';

    /** The reader's weekly agenda. */
    public const string AGENDA = 'agenda';

    /** The reader's main list. */
    public const string MAIN = 'main';

    /** The built-in list "everything current", for a reader without a list of their own. */
    public const string FALLBACK = 'fallback';

    /** @param  int|string  $value  a list or `all` */
    public function __construct(
        public int|string $value,
        public ?string $name,
        public ?ListDefinition $definition,
        public string $reason,
    ) {}
}
