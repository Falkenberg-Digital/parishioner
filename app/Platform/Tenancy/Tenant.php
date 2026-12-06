<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * One entry of the tenant registry: what it takes to identify a tenant and reach its database, and
 * nothing else (NFR-TEN-013, ADR-0031 item 2). The database password never appears in a dump.
 */
final readonly class Tenant
{
    private const string KEY = '/^[a-z][a-z0-9-]{0,38}[a-z0-9]$/';

    public function __construct(
        public int $id,
        public string $key,
        public TenantStatus $status,
        public string $database,
        public string $username,
        #[SensitiveParameter] private string $password,
    ) {
        if ($id < 1) {
            throw new InvalidArgumentException('A tenant identifier is a positive number.');
        }
        self::assertKey($key);
        if ($database === '' || $username === '') {
            throw new InvalidArgumentException("Tenant {$key} needs a database and a database user.");
        }
    }

    /** A key is lower case letters, digits and inner hyphens, 2 to 40 characters: it names files and cache entries. */
    public static function assertKey(string $key): void
    {
        if (preg_match(self::KEY, $key) !== 1) {
            throw new InvalidArgumentException("{$key} is not a tenant key: use 2 to 40 lower case letters, digits and inner hyphens.");
        }
    }

    public function password(): string
    {
        return $this->password;
    }

    public function withStatus(TenantStatus $status): self
    {
        return new self($this->id, $this->key, $status, $this->database, $this->username, $this->password);
    }

    /** @return array<string, int|string> */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'status' => $this->status->value, 'database' => $this->database, 'username' => $this->username];
    }
}
