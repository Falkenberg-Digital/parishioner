<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Database;

use Illuminate\Database\ConnectionInterface;

/**
 * Prepares a database that the hosting's provisioning interface created with the server default
 * utf8mb3: while it is still empty, it is converted to the application's character set and
 * collation, and the result is checked (ADR-0019 item 1). Runs on the migration user's connection.
 */
final readonly class DatabaseProvisioner
{
    public function __construct(
        private ConnectionInterface $connection,
        private string $charset,
        private string $collation,
    ) {}

    /** @throws ProvisioningRefused when the name is invalid, the database is missing or already holds tables */
    public function provision(string $database): ProvisioningOutcome
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) !== 1) {
            throw new ProvisioningRefused("{$database} is not a database name this command accepts.");
        }
        if ($this->defaults($database) === [$this->charset, $this->collation]) {
            return ProvisioningOutcome::AlreadyConverted;
        }
        $tables = $this->connection->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [$database],
        );
        $tables = is_numeric($tables) ? (int) $tables : -1;
        if ($tables !== 0) {
            throw new ProvisioningRefused("{$database} already holds {$tables} tables; only an empty database is converted.");
        }

        $this->connection->statement("ALTER DATABASE `{$database}` CHARACTER SET {$this->charset} COLLATE {$this->collation}");

        $after = $this->defaults($database);
        if ($after !== [$this->charset, $this->collation]) {
            throw new ProvisioningRefused("{$database} reports ".implode(' / ', $after)." after the conversion, not {$this->charset} / {$this->collation}.");
        }

        return ProvisioningOutcome::Converted;
    }

    /** @return array{string, string} */
    private function defaults(string $database): array
    {
        $row = $this->connection->selectOne(
            'SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$database],
        );
        if (! is_object($row) || ! isset($row->charset, $row->collation) || ! is_string($row->charset) || ! is_string($row->collation)) {
            throw new ProvisioningRefused("{$database} does not exist or the migration user cannot see it.");
        }

        return [$row->charset, $row->collation];
    }
}
