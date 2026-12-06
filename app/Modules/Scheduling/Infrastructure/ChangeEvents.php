<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Domain\ChangeRules;
use App\Platform\Outbox\Outbox;
use App\Platform\Time\Clock;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * Writes the change events of bookings (ADR-0059 items 1, 2 and 4): raises the booking's revision
 * and adds one outbox message keyed by booking and revision, in the caller's transaction.
 */
final readonly class ChangeEvents
{
    public const string KEY = 'booking.changed';

    public function __construct(
        private DatabaseManager $databases,
        private Outbox $outbox,
        private Clock $clock,
    ) {}

    /**
     * Records one change. A change other than the creation raises the revision first; a change with
     * no changed attribute writes nothing, except a creation and a deletion.
     *
     * @param  array<string, array{mixed, mixed}>  $changes
     */
    public function record(int $booking, BookingChangeKind $change, array $changes, ?int $account): void
    {
        $changes = ChangeRules::effective($changes);
        if ($changes === [] && ! in_array($change, [BookingChangeKind::Created, BookingChangeKind::Deleted], true)) {
            return;
        }
        if ($change !== BookingChangeKind::Created) {
            $this->db()->table('bookings')->where('id', $booking)->increment('revision');
        }
        $row = $this->db()->table('bookings')->where('id', $booking)->first(['revision', 'kind'])
            ?? throw new InvalidArgumentException("No booking {$booking}.");
        $revision = is_numeric($row->revision ?? null) ? (int) $row->revision : 1;
        $this->outbox->add(self::KEY.":{$booking}:{$revision}", DeliverBookingChange::class, [
            'booking' => $booking,
            'revision' => $revision,
            'kind' => is_string($row->kind ?? null) ? $row->kind : '',
            'change' => $change->value,
            'changes' => $changes,
            'account' => $account,
            'at' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
