<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * One calendar day entry: a holiday on a local date, for the whole tenant or one parish (ADR-0067
 * item 1), or a date of a print channel, which names its channel and no parish (ADR-0098 item 5).
 */
final readonly class CalendarDay
{
    public function __construct(
        public int $id,
        public CalendarDayKind $kind,
        public string $day,
        public string $label,
        public ?string $colour,
        public ?int $parish,
        public ?int $printChannel = null,
    ) {}
}
