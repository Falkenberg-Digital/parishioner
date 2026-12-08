<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The state of the last change notice per record (FR-PUB-060 criterion 2, INT-WEB-019, ADR-0100
 * item 12): waiting, delivered, failed with the time and reason of the attempt, or given up after
 * a day. It holds the kind, the record and a technical reason, never personal data.
 */
final readonly class WebsiteDeliveries
{
    public const string PENDING = 'pending';

    public const string DELIVERED = 'delivered';

    public const string FAILED = 'failed';

    public const string GIVEN_UP = 'given_up';

    private const string TABLE = 'website_deliveries';

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(private DatabaseManager $databases, private Clock $clock) {}

    /** A new notice for the record replaces the state of the previous one. */
    public function queued(string $kind, int $record): void
    {
        $this->db()->table(self::TABLE)->upsert(
            [['kind' => $kind, 'record' => $record, 'state' => self::PENDING, 'attempts' => 0, 'changed_at' => $this->now(), 'attempted_at' => null, 'reason' => null]],
            ['kind', 'record'],
            ['state', 'attempts', 'changed_at', 'attempted_at', 'reason'],
        );
    }

    public function delivered(string $kind, int $record): void
    {
        $this->attempt($kind, $record, ['state' => self::DELIVERED, 'reason' => null, 'delivered_at' => $this->now()]);
    }

    public function failed(string $kind, int $record, string $reason): void
    {
        $this->attempt($kind, $record, ['state' => self::FAILED, 'reason' => mb_substr($reason, 0, 120)]);
    }

    public function gaveUp(string $kind, int $record): void
    {
        $this->db()->table(self::TABLE)->where('kind', $kind)->where('record', $record)->update(['state' => self::GIVEN_UP]);
    }

    public function of(string $kind, int $record): ?WebsiteDelivery
    {
        return $this->many($kind, [$record])[$record] ?? null;
    }

    /**
     * @param  list<int>  $records
     * @return array<int, WebsiteDelivery>
     */
    public function many(string $kind, array $records): array
    {
        $found = [];
        if ($records === []) {
            return $found;
        }
        foreach ($this->db()->table(self::TABLE)->where('kind', $kind)->whereIn('record', $records)->get() as $row) {
            $values = get_object_vars($row);
            $record = is_numeric($values['record'] ?? null) ? (int) $values['record'] : 0;
            $found[$record] = new WebsiteDelivery(
                is_string($values['state'] ?? null) ? $values['state'] : self::PENDING,
                is_numeric($values['attempts'] ?? null) ? (int) $values['attempts'] : 0,
                self::instant($values['attempted_at'] ?? null),
                is_string($values['reason'] ?? null) ? $values['reason'] : null,
                self::instant($values['delivered_at'] ?? null),
            );
        }

        return $found;
    }

    /** @param array<string, mixed> $values */
    private function attempt(string $kind, int $record, array $values): void
    {
        $this->db()->table(self::TABLE)->where('kind', $kind)->where('record', $record)
            ->update(['attempts' => $this->db()->raw('attempts + 1'), 'attempted_at' => $this->now()] + $values);
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    private static function instant(mixed $value): ?DateTimeImmutable
    {
        $instant = is_string($value) ? DateTimeImmutable::createFromFormat(self::FORMAT, $value, new DateTimeZone('UTC')) : false;

        return $instant === false ? null : $instant;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
