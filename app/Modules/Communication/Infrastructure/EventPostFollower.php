<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Scheduling\Contracts\BookingChange;
use App\Modules\Scheduling\Contracts\BookingChangeListener;

/**
 * Moves the period of an event post when its booking moves (FR-PUB-039, ADR-0099 item 13): a start
 * relative to the booking and an end at its start or its registration deadline (FR-REG-004 criterion 3,
 * ADR-0104 item 4) follow it; the modes stay, and nothing is noticed
 * or audited as a change of the post.
 */
final readonly class EventPostFollower implements BookingChangeListener
{
    public function __construct(private PostTable $posts) {}

    public function changed(BookingChange $change): void
    {
        if (array_key_exists('start', $change->changes) || array_key_exists('registrationDeadline', $change->changes)) {
            $this->posts->followBooking($change->booking);
        }
    }
}
