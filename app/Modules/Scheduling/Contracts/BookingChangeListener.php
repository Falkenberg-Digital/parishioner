<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Receives every committed booking change once (ADR-0059 item 5). A module registers its listener
 * under the container tag `scheduling.booking-change-listeners`. It runs inside the consumer's
 * transaction: its database changes happen once per event, and an effect outside the database
 * follows its own outbox message.
 */
interface BookingChangeListener
{
    public const string TAG = 'scheduling.booking-change-listeners';

    public function changed(BookingChange $change): void;
}
