<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * One column of a list (FR-LST-012, ADR-0080 items 1 and 2): an attribute of the criteria catalog by
 * its name, with a heading of the list's own and a width when the list sets them.
 */
final readonly class ListColumn
{
    /** The columns of a definition that names none (ADR-0080 item 2). */
    public const int MAX = 20;

    public const int LABEL_LENGTH = 60;

    public const array DEFAULTS = ['start', 'title', 'booking_kind', 'status', 'rooms', 'parishes'];

    /** The columns without a micro statistic: what only some readers of a booking may see (ADR-0080 item 10, ADR-0095 item 1). */
    public const array UNCOUNTED = ['internal_remarks', 'assigned_person_absent'];

    /**
     * @param  ?string  $label  the heading instead of the attribute's name
     * @param  ?string  $width  `narrow`, `medium` or `wide`; without one the type of the attribute decides
     */
    public function __construct(public string $attribute, public ?string $label = null, public ?string $width = null) {}
}
