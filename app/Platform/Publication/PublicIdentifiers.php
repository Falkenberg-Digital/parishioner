<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The public identifiers of the records public output shows (INT-WEB-009, ADR-0100 item 3): twenty
 * random letters and digits per record of a kind, made the first time they are asked for and kept
 * for the life of the record. They say nothing about the tenant, the kind or the order of creation.
 */
final readonly class PublicIdentifiers
{
    public const int LENGTH = 20;

    /** The kinds of record a public identifier stands for. */
    public const string BOOKING = 'booking';

    public const string POST = 'post';

    public const string AREA = 'area';

    public const string POST_FILE = 'post_file';

    public const string DOCUMENT = 'document';

    private const string ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    private const string TABLE = 'public_identifiers';

    public function __construct(private DatabaseManager $databases) {}

    public function of(string $kind, int $record): string
    {
        return $this->many($kind, [$record])[$record];
    }

    /**
     * The identifiers of the records, made where missing.
     *
     * @param  list<int>  $records
     * @return array<int, string>
     */
    public function many(string $kind, array $records): array
    {
        $records = array_values(array_unique($records));
        $found = $this->stored($kind, $records);
        foreach (array_diff($records, array_keys($found)) as $record) {
            $found[$record] = $this->make($kind, $record);
        }

        return $found;
    }

    /** The record of a kind behind a public identifier, if there is one. */
    public function record(string $kind, string $public): ?int
    {
        if (preg_match('/^[A-Za-z0-9]{'.self::LENGTH.'}$/', $public) !== 1) {
            return null;
        }
        $record = $this->db()->table(self::TABLE)->where('kind', $kind)->where('public_id', $public)->value('record');

        return is_numeric($record) ? (int) $record : null;
    }

    /** Whether the record was ever given out, so that the website may know it. */
    public function issued(string $kind, int $record): bool
    {
        return $this->db()->table(self::TABLE)->where('kind', $kind)->where('record', $record)->exists();
    }

    public static function random(): string
    {
        $value = '';
        for ($index = 0; $index < self::LENGTH; $index++) {
            $value .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $value;
    }

    /**
     * @param  list<int>  $records
     * @return array<int, string>
     */
    private function stored(string $kind, array $records): array
    {
        $found = [];
        if ($records === []) {
            return $found;
        }
        foreach ($this->db()->table(self::TABLE)->where('kind', $kind)->whereIn('record', $records)->get(['record', 'public_id']) as $row) {
            if (is_numeric($row->record ?? null) && is_string($row->public_id ?? null)) {
                $found[(int) $row->record] = $row->public_id;
            }
        }

        return $found;
    }

    private function make(string $kind, int $record): string
    {
        $public = self::random();
        try {
            $this->db()->table(self::TABLE)->insert(['kind' => $kind, 'record' => $record, 'public_id' => $public]);
        } catch (UniqueConstraintViolationException) {
            // A parallel request made it first, or the random value was taken: read what stands.
            return $this->stored($kind, [$record])[$record] ?? $this->make($kind, $record);
        }

        return $public;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
