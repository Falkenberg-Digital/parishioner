<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Scheduling\Contracts\BookingCondition;

/**
 * What a full-text query asks of a booking (FR-SRC-021, ADR-0082 item 3): every word begins a word
 * of one of its texts, or of the name of one of its rooms or of a person assigned to it. The
 * full-text criterion, the narrowing of a result and the quick search all ask here.
 */
interface FullText
{
    /**
     * @param  list<string>  $words  from `SearchWords::of`; without a word no booking is found
     */
    public function condition(array $words): BookingCondition;
}
