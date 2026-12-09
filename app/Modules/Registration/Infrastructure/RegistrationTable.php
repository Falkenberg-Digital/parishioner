<?php

declare(strict_types=1);

namespace App\Modules\Registration\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Registration\Contracts\RegistrationDraft;
use App\Modules\Registration\Contracts\RegistrationEntry;
use App\Modules\Registration\Contracts\RegistrationList;
use App\Modules\Registration\Contracts\RegistrationProblem;
use App\Modules\Registration\Contracts\Registrations;
use App\Modules\Registration\Contracts\RegistrationStatus;
use App\Modules\Registration\Domain\RegistrationRules;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The registration requests in the tenant database (ADR-0104 items 5 to 7). The contact details of a
 * request leave this class only for a reader who holds view personal contact data or is the account
 * of the booking's registration contact (FR-REG-012); the audit trail keeps ids and statuses only.
 */
final readonly class RegistrationTable implements Registrations
{
    private const string TABLE = 'registration_entries';

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private Bookings $bookings,
        private Accounts $accounts,
        private Permissions $permissions,
        private People $people,
        private OptionalModules $modules,
    ) {}

    public function of(int $booking, int $account): ?RegistrationList
    {
        $event = $this->event($booking);
        if ($event === null) {
            return null;
        }
        $editor = $this->bookings->access($event, $account)->edit;
        $contact = $this->isContact($event, $account);
        $reads = $contact || $this->permissions->allows($account, Permission::ViewContactData);
        $entries = [];
        foreach ($this->db()->table(self::TABLE)->where('booking_id', $booking)->orderBy('recorded_at')->orderBy('id')->get()->all() as $row) {
            /** @var array<string, mixed> $values */
            $values = get_object_vars($row);
            $entries[] = self::entry($values, $reads);
        }

        return new RegistrationList(
            $booking,
            $event->registrationDeadline,
            $event->registrationPerson,
            $entries,
            RegistrationRules::counts(array_map(static fn (RegistrationEntry $entry): string => $entry->status->value, $entries)),
            ! RegistrationRules::late($event->registrationDeadline, $this->clock->now(), $editor) && ($editor || $contact),
            $editor || $contact,
            $reads,
        );
    }

    public function record(int $booking, RegistrationDraft $draft, int $account): int|RegistrationProblem
    {
        $event = $this->event($booking);
        if ($event === null) {
            return RegistrationProblem::Unavailable;
        }
        $editor = $this->bookings->access($event, $account)->edit;
        if (! $editor && ! $this->isContact($event, $account)) {
            return RegistrationProblem::NotPermitted;
        }
        $now = $this->clock->now();
        if (RegistrationRules::late($event->registrationDeadline, $now, $editor)) {
            return RegistrationProblem::DeadlinePassed;
        }
        $values = RegistrationRules::values($draft->contactName, $draft->contactEmail, $draft->contactPhone);
        if (is_string($values)) {
            return RegistrationProblem::from($values);
        }
        if ($draft->person !== null && $this->people->displayName($draft->person) === null) {
            return RegistrationProblem::UnknownPerson;
        }

        return $this->db()->transaction(function () use ($booking, $draft, $values, $now, $account): int {
            $id = $this->db()->table(self::TABLE)->insertGetId([
                'booking_id' => $booking,
                'person_id' => $draft->person,
                'contact_name' => $values['name'],
                'contact_email' => $values['email'],
                'contact_phone' => $values['phone'],
                'status' => RegistrationStatus::Requested->value,
                'recorded_at' => $now->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
                'recorded_by' => $account,
            ]);
            $this->audit->record('registration.recorded', 'registration_entry', $id, null, ['booking' => $booking, 'status' => RegistrationStatus::Requested->value]);

            return $id;
        });
    }

    public function changeStatus(int $entry, RegistrationStatus $status, int $account): ?RegistrationProblem
    {
        $booking = $this->db()->table(self::TABLE)->where('id', $entry)->value('booking_id');
        $event = is_numeric($booking) ? $this->event((int) $booking) : null;
        if ($event === null) {
            return RegistrationProblem::Unavailable;
        }
        if (! $this->bookings->access($event, $account)->edit && ! $this->isContact($event, $account)) {
            return RegistrationProblem::NotPermitted;
        }
        $this->db()->transaction(function () use ($entry, $status, $account): void {
            $before = $this->db()->table(self::TABLE)->where('id', $entry)->lockForUpdate()->value('status');
            if ($before === $status->value) {
                return;
            }
            $this->db()->table(self::TABLE)->where('id', $entry)->update([
                'status' => $status->value,
                'status_changed_at' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
                'status_changed_by' => $account,
            ]);
            $this->audit->record('registration.status_changed', 'registration_entry', $entry, ['status' => $before], ['status' => $status->value]);
        });

        return null;
    }

    /** The event the requests belong to, while the module is on. */
    private function event(int $booking): ?Booking
    {
        if (! $this->modules->isEnabled(OptionalModules::REGISTRATION)) {
            return null;
        }
        $found = $this->bookings->find($booking);

        return $found !== null && $found->kind === BookingKind::Event && $found->deletedAt === null ? $found : null;
    }

    /** Whether the account is the account of the booking's registration contact (FR-REG-012 criterion 2). */
    private function isContact(Booking $event, int $account): bool
    {
        return $event->registrationPerson !== null && $this->accounts->find($account)?->personId === $event->registrationPerson;
    }

    /** @param array<string, mixed> $row */
    private static function entry(array $row, bool $reads): RegistrationEntry
    {
        $text = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $int = static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;

        return new RegistrationEntry(
            (int) $int($row['id']),
            (int) $int($row['booking_id']),
            $int($row['person_id']),
            (string) $text($row['contact_name']),
            $reads ? $text($row['contact_email']) : null,
            $reads ? $text($row['contact_phone']) : null,
            RegistrationStatus::from((string) $text($row['status'])),
            new DateTimeImmutable((string) $text($row['recorded_at']), new DateTimeZone('UTC')),
            $int($row['recorded_by']),
        );
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
